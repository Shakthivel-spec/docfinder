<?php

namespace App\Services;

use App\Models\DoctorProfile;
use App\Models\Hospital;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** Patient-facing doctor search (shared by web and API). Only bookable doctors are ever returned. */
class DoctorDirectory
{
    public const SORTS = ['name', 'fee_asc', 'fee_desc', 'experience'];

    /** A single bookable doctor by USER id, or null (inactive/unapproved doctors are invisible to patients). */
    public function find(int $userId): ?DoctorProfile
    {
        return DoctorProfile::query()->bookable()->with(['user', 'specialty'])->where('user_id', $userId)->first();
    }

    /**
     * @param  array{q?: ?string, specialty_id?: ?int, mode?: ?string, fee_min?: ?int, fee_max?: ?int, sort?: ?string}  $filters
     *
     * One joined query instead of correlated EXISTS / ORDER BY subqueries per row: the users and specialties
     * tables are joined once, so the name / specialty search, the "bookable" rules and the name sort all read
     * the same two joined rows. Combined with the (approval_status, specialty_id, ...) indexes this keeps the
     * list fast as the directory grows.
     */
    public function search(array $filters, int $perPage = 12): LengthAwarePaginator
    {
        $query = DoctorProfile::query()
            ->select('doctor_profiles.*')
            ->join('users', 'users.id', '=', 'doctor_profiles.user_id')
            ->join('specialties', 'specialties.id', '=', 'doctor_profiles.specialty_id')
            // The "bookable" rules (see DoctorProfile::scopeBookable), expressed on the joined rows.
            ->where('doctor_profiles.approval_status', 'approved')
            ->where('users.status', 'active')
            ->where(fn (Builder $h) => $h->whereNull('users.hospital_id')->orWhereIn('users.hospital_id', Hospital::bookable()->select('id')))
            ->whereNull('users.deleted_at')
            ->where('specialties.status', 'active')
            ->whereNull('specialties.deleted_at')
            ->with(['user.hospital', 'specialty']);

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function (Builder $w) use ($like) {
                $w->where('users.name', 'like', $like)
                    ->orWhere('specialties.name', 'like', $like)
                    ->orWhere('doctor_profiles.qualifications', 'like', $like);
            });
        }

        if (! empty($filters['hospital_id'])) {
            $query->where('users.hospital_id', (int) $filters['hospital_id']);
        }

        if (! empty($filters['specialty_id'])) {
            $query->where('doctor_profiles.specialty_id', (int) $filters['specialty_id']);
        }

        if (! empty($filters['mode'])) {
            $query->whereJsonContains('doctor_profiles.consultation_modes', $filters['mode']);
        }

        if (isset($filters['fee_min']) && $filters['fee_min'] !== '') {
            $query->where('doctor_profiles.consultation_fee', '>=', (int) $filters['fee_min']);
        }
        if (isset($filters['fee_max']) && $filters['fee_max'] !== '') {
            $query->where('doctor_profiles.consultation_fee', '<=', (int) $filters['fee_max']);
        }

        // The id is the final tie-breaker so pages never repeat or skip a doctor when the sort key is shared.
        match ($filters['sort'] ?? 'name') {
            'fee_asc' => $query->orderBy('doctor_profiles.consultation_fee'),
            'fee_desc' => $query->orderByDesc('doctor_profiles.consultation_fee'),
            'experience' => $query->orderByDesc('doctor_profiles.experience_years'),
            default => $query->orderBy('users.name'),
        };
        $query->orderBy('doctor_profiles.id');

        return $query->paginate($perPage)->withQueryString();
    }
}
