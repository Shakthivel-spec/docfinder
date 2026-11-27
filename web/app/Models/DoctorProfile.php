<?php

namespace App\Models;

use App\Enums\ConsultationMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorProfile extends Model
{
    protected $fillable = [
        'user_id', 'specialty_id', 'title', 'qualifications', 'experience_years', 'bio',
        'license_number', 'profile_photo', 'consultation_fee', 'duration_minutes', 'buffer_minutes',
        'consultation_modes', 'can_manage_availability', 'approval_status', 'messages_muted',
    ];

    protected function casts(): array
    {
        return [
            'consultation_modes' => 'array',
            'can_manage_availability' => 'boolean',
            'messages_muted' => 'boolean',
            'consultation_fee' => 'integer',
            'duration_minutes' => 'integer',
            'buffer_minutes' => 'integer',
            'experience_years' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class)->withTrashed();
    }

    /** @return list<ConsultationMode> */
    public function modes(): array
    {
        return collect($this->consultation_modes ?? [])
            ->map(fn ($m) => ConsultationMode::tryFrom($m))
            ->filter()
            ->values()
            ->all();
    }

    public function offersMode(ConsultationMode $mode): bool
    {
        return in_array($mode->value, $this->consultation_modes ?? [], true);
    }

    public function displayName(): string
    {
        return trim(($this->title ? $this->title.' ' : '').$this->user->name);
    }

    /** Doctors visible to patients: active account and approved profile. */
    public function scopeBookable(Builder $query): Builder
    {
        return $query->where('approval_status', 'approved')
            ->whereHas('user', fn (Builder $q) => $q->where('status', 'active')
                ->where(fn (Builder $h) => $h->whereNull('hospital_id')->orWhereIn('hospital_id', Hospital::bookable()->select('id'))))
            ->whereHas('specialty', fn (Builder $q) => $q->where('status', 'active'));
    }
}
