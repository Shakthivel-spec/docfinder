<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Exceptions\BookingRuleException;
use App\Models\Appointment;
use App\Models\ConsultationNote;
use App\Models\User;
use App\Services\Video\VideoService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Writes and queries consultation notes. Authorisation (who may see / edit) lives in ConsultationNotePolicy;
 * this class owns the business rules: when notes can be started, draft vs final, and the history filters.
 */
class ConsultationNoteService
{
    /** Statuses of an appointment that actually took place or is taking place. */
    private const NOTABLE = [AppointmentStatus::Confirmed, AppointmentStatus::InProgress, AppointmentStatus::Completed];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly VideoService $video,
    ) {}

    /** Why notes cannot be written for this appointment right now, or null when they can. */
    public function blocker(Appointment $appointment): ?string
    {
        if (! in_array($appointment->status, self::NOTABLE, true)) {
            return 'Notes can only be written for confirmed or completed consultations.';
        }
        if (now()->lt($this->video->joinWindow($appointment)['opens_at'])) {
            return 'Notes can be written once the consultation room opens.';
        }

        return null;
    }

    /** @param array<string, mixed> $data validated payload (see SaveConsultationNoteRequest) */
    public function create(User $doctor, Appointment $appointment, array $data): ConsultationNote
    {
        if ($reason = $this->blocker($appointment)) {
            throw new BookingRuleException('notes_unavailable', $reason);
        }

        try {
            return DB::transaction(function () use ($doctor, $appointment, $data) {
                $final = ($data['status'] ?? ConsultationNote::DRAFT) === ConsultationNote::FINAL;

                return ConsultationNote::create([
                    ...$this->fields($data),
                    'appointment_id' => $appointment->id,
                    'video_session_id' => $appointment->videoSession?->id,
                    'doctor_id' => $doctor->id,
                    'patient_id' => $appointment->patient_id,
                    'consultation_date' => $appointment->starts_at,
                    'status' => $final ? ConsultationNote::FINAL : ConsultationNote::DRAFT,
                    'finalized_at' => $final ? now() : null,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // A double tap, or a retry after a lost response: the unique appointment_id makes a second row impossible.
            $existing = ConsultationNote::where('appointment_id', $appointment->id)->value('id');
            throw new BookingRuleException('note_exists', 'Notes already exist for this consultation. Open them to continue editing.', 409, $existing);
        }
    }

    /** @param array<string, mixed> $data validated payload */
    public function update(ConsultationNote $note, array $data): ConsultationNote
    {
        return DB::transaction(function () use ($note, $data) {
            $locked = ConsultationNote::whereKey($note->id)->lockForUpdate()->firstOrFail();
            $wantsFinal = ($data['status'] ?? $locked->status) === ConsultationNote::FINAL;

            // Once the patient could see it, a note is a record: it can be amended but not withdrawn into a draft.
            if ($locked->isFinal() && ! $wantsFinal) {
                throw new BookingRuleException('note_finalised', 'Saved notes can be edited but not turned back into a draft.');
            }

            $locked->fill($this->fields($data));
            if ($wantsFinal && ! $locked->isFinal()) {
                $locked->status = ConsultationNote::FINAL;
                $locked->finalized_at = now();
            }
            if ($locked->isDirty()) {
                $locked->revision = $locked->revision + 1;
                $locked->save();
            }

            return $locked;
        });
    }

    /**
     * Notes visible to $viewer, newest consultation first unless told otherwise.
     * Doctors get everything they wrote (drafts included); patients only finalised notes about themselves.
     *
     * @param array{period?: ?string, from?: ?string, to?: ?string, q?: ?string, sort?: ?string, per_page?: ?int} $filters
     */
    public function history(User $viewer, array $filters): LengthAwarePaginator
    {
        $query = ConsultationNote::query()->with(['doctor.doctorProfile.specialty', 'patient.customerProfile', 'appointment']);

        if ($viewer->isDoctor()) {
            $query->where('doctor_id', $viewer->id);
        } else {
            $query->where('patient_id', $viewer->id)->final();
        }

        [$from, $to] = $this->range($filters);
        if ($from) {
            $query->where('consultation_date', '>=', $from);
        }
        if ($to) {
            $query->where('consultation_date', '<=', $to);
        }

        if (filled($filters['q'] ?? null)) {
            $like = '%'.addcslashes(trim($filters['q']), '%_\\').'%';
            // Search the OTHER person (a doctor looks for patients, a patient for doctors), plus the reference
            // and the diagnosis, so "fever" or "APT-1234" also find the right record.
            $other = $viewer->isDoctor() ? 'patient' : 'doctor';
            $query->where(function (Builder $q) use ($like, $other) {
                $q->whereHas($other, fn (Builder $u) => $u->where('name', 'like', $like))
                    ->orWhere('diagnosis', 'like', $like)
                    ->orWhereHas('appointment', fn (Builder $a) => $a->where('reference', 'like', $like));
            });
        }

        ($filters['sort'] ?? 'newest') === 'oldest'
            ? $query->orderBy('consultation_date')->orderBy('id')
            : $query->orderByDesc('consultation_date')->orderByDesc('id');

        return $query->paginate($filters['per_page'] ?? 20)->withQueryString();
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable} UTC bounds; "a day" is a day in the platform timezone */
    private function range(array $filters): array
    {
        $tz = $this->settings->timezone();
        $now = CarbonImmutable::now($tz);

        return match ($filters['period'] ?? null) {
            'today' => [$now->startOfDay()->utc(), $now->endOfDay()->utc()],
            'week' => [$now->startOfWeek()->utc(), $now->endOfWeek()->utc()],
            'month' => [$now->startOfMonth()->utc(), $now->endOfMonth()->utc()],
            default => [
                filled($filters['from'] ?? null) ? CarbonImmutable::createFromFormat('Y-m-d', $filters['from'], $tz)->startOfDay()->utc() : null,
                filled($filters['to'] ?? null) ? CarbonImmutable::createFromFormat('Y-m-d', $filters['to'], $tz)->endOfDay()->utc() : null,
            ],
        };
    }

    /** Only the editable clinical columns; blanks become null so an emptied field really clears. */
    private function fields(array $data): array
    {
        $out = [];
        foreach ([...ConsultationNote::TEXT_FIELDS, 'follow_up_date'] as $field) {
            if (array_key_exists($field, $data)) {
                $out[$field] = filled($data[$field]) ? $data[$field] : null;
            }
        }
        if (array_key_exists('prescribed_medicines', $data)) {
            $out['prescribed_medicines'] = collect($data['prescribed_medicines'] ?? [])
                ->map(fn (array $m) => array_filter([
                    'name' => trim((string) ($m['name'] ?? '')),
                    'dosage' => trim((string) ($m['dosage'] ?? '')),
                    'frequency' => trim((string) ($m['frequency'] ?? '')),
                    'duration' => trim((string) ($m['duration'] ?? '')),
                    'instructions' => trim((string) ($m['instructions'] ?? '')),
                ], fn ($v) => $v !== ''))
                ->filter(fn (array $m) => isset($m['name']))
                ->values()->all() ?: null;
        }

        return $out;
    }
}
