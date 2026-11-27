<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Exceptions\BookingRuleException;
use App\Models\Appointment;
use App\Models\DoctorAvailability;
use App\Models\DoctorUnavailableDate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Manages a doctor's weekly hours, breaks and time off. Used by the doctor portal, admin and API. */
class DoctorAvailabilityService
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * Replace the whole weekly schedule atomically.
     *
     * @param  list<array{weekday: int, start_time: string, end_time: string}>  $hours
     * @param  list<array{weekday: int, start_time: string, end_time: string}>  $breaks
     * @param  bool  $acknowledgeConflicts  resolution for a schedule that no longer covers existing bookings: the doctor explicitly keeps them
     * @return Collection<int, Appointment> upcoming appointments the new schedule no longer covers (empty when none). Existing bookings
     *                                      are NEVER cancelled or moved (a booking is a promise to a patient). When some exist the change
     *                                      is REFUSED (409 schedule_conflicts) until the doctor either resolves them (cancels them through the
     *                                      normal flow) or confirms with $acknowledgeConflicts = true; then the doctor and those patients are told.
     */
    public function replaceWeekly(User $doctor, array $hours, array $breaks = [], bool $acknowledgeConflicts = false): Collection
    {
        $this->assertNoOverlaps($hours, 'working hours');
        $this->assertNoOverlaps($breaks, 'breaks');

        // A break must sit inside a working window on the same weekday.
        foreach ($breaks as $break) {
            $inside = collect($hours)->contains(fn ($h) => $h['weekday'] === $break['weekday']
                && $h['start_time'] <= $break['start_time'] && $h['end_time'] >= $break['end_time']);

            if (! $inside) {
                throw new BookingRuleException('invalid_break', 'Each break must fall inside that day\'s working hours.');
            }
        }

        $affected = $this->appointmentsOutsideSchedule($doctor, $hours, $breaks);
        if ($affected->isNotEmpty() && ! $acknowledgeConflicts) {
            $n = $affected->count();
            throw new BookingRuleException('schedule_conflicts',
                "$n upcoming appointment".($n === 1 ? '' : 's').' fall outside the new schedule. They will not be cancelled. Cancel or resolve them first, or confirm that they stay booked and save again.',
                409, details: ['conflicts' => $affected->map(fn (Appointment $a) => [
                    'id' => $a->id,
                    'reference' => $a->reference,
                    'patient' => $a->patient?->name,
                    'starts_at' => $a->starts_at->utc()->toIso8601String(),
                    'ends_at' => $a->ends_at->utc()->toIso8601String(),
                    'starts_at_local' => $a->startsAtLocal()->format('Y-m-d H:i'),
                    'ends_at_local' => $a->endsAtLocal()->format('Y-m-d H:i'),
                ])->values()->all()]);
        }

        DB::transaction(function () use ($doctor, $hours, $breaks) {
            DoctorAvailability::where('doctor_id', $doctor->id)->delete();

            foreach ($hours as $row) {
                DoctorAvailability::create($this->row($doctor, $row, DoctorAvailability::WORK));
            }
            foreach ($breaks as $row) {
                DoctorAvailability::create($this->row($doctor, $row, DoctorAvailability::BREAK));
            }
        });

        $this->notifyAffected($doctor, $affected);

        return $affected;
    }

    /**
     * Non-blocking advice about a schedule: working windows shorter than the consultation can never produce a slot.
     *
     * @param  list<array{weekday: int, start_time: string, end_time: string}>  $hours
     * @return list<string>
     */
    public function warnings(User $doctor, array $hours): array
    {
        $duration = app(\App\Services\Availability\AvailabilityService::class)->durationFor($doctor);
        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        $minutes = fn (string $hm) => ((int) substr($hm, 0, 2)) * 60 + (int) substr($hm, 3, 2);
        $out = [];

        foreach ($hours as $w) {
            if ($minutes($w['end_time']) - $minutes($w['start_time']) < $duration) {
                $out[] = "{$days[(int) $w['weekday']]} ".substr($w['start_time'], 0, 5).'–'.substr($w['end_time'], 0, 5)." is shorter than the {$duration}-minute consultation, so it offers no slots.";
            }
        }

        return $out;
    }

    /**
     * Upcoming appointments that do not sit inside the given weekly schedule: no working window that day, outside every
     * window, or overlapping a break. Evaluated in the platform timezone (IST), the one the weekly hours are written in.
     *
     * @param  list<array{weekday: int, start_time: string, end_time: string}>  $hours
     * @param  list<array{weekday: int, start_time: string, end_time: string}>  $breaks
     * @return Collection<int, Appointment>
     */
    public function appointmentsOutsideSchedule(User $doctor, array $hours, array $breaks): Collection
    {
        $work = collect($hours);
        $breaks = collect($breaks);

        return Appointment::query()
            ->with(['patient', 'doctor.doctorProfile'])
            ->where('doctor_id', $doctor->id)
            ->whereIn('status', array_column(AppointmentStatus::upcoming(), 'value'))
            ->where('ends_at', '>', now())
            ->orderBy('starts_at')
            ->get()
            ->filter(function (Appointment $a) use ($work, $breaks) {
                $start = $a->startsAtLocal();
                $end = $a->endsAtLocal();
                $day = $start->dayOfWeek;
                $s = $start->format('H:i');
                $e = $end->isSameDay($start) ? $end->format('H:i') : '24:00';

                $inWindow = $work->contains(fn ($w) => (int) $w['weekday'] === $day && substr($w['start_time'], 0, 5) <= $s && substr($w['end_time'], 0, 5) >= $e);
                $inBreak = $breaks->contains(fn ($b) => (int) $b['weekday'] === $day && substr($b['start_time'], 0, 5) < $e && $s < substr($b['end_time'], 0, 5));

                return ! $inWindow || $inBreak;
            })
            ->values();
    }

    /** Tells the doctor (one summary) and each affected patient that their booking stands but the schedule changed. */
    private function notifyAffected(User $doctor, Collection $affected): void
    {
        if ($affected->isEmpty()) {
            return;
        }

        try {
            $notifier = app(Notifier::class);
            $n = $affected->count();
            $first = $affected->first();

            $notifier->send($doctor, 'availability_changed', 'Schedule updated',
                "$n upcoming appointment".($n === 1 ? ' is' : 's are').' outside your new hours (the next: '.$first->startsAtLocal()->format('D, j M, g:i A T').'). They stay booked; contact those patients if you cannot attend.',
                ['route' => $notifier->appointmentRoute($first, $doctor), 'appointment_id' => $first->id], 'avail-doc:'.$doctor->id.':'.md5($affected->pluck('id')->implode(',')), 10);

            foreach ($affected as $a) {
                $name = $doctor->doctorProfile?->displayName() ?? $doctor->name;
                $notifier->send($a->patient, 'availability_changed', 'Doctor schedule changed',
                    "$name changed their working hours. Your appointment on ".$a->startsAtLocal()->format('D, j M Y, g:i A').' – '.$a->endsAtLocal()->format('g:i A T').' is still booked; you can reschedule it from the appointment page.',
                    ['route' => $notifier->appointmentRoute($a, $a->patient), 'appointment_id' => $a->id], 'avail-pat:'.$a->id, 10);
            }
        } catch (\Throwable $e) {
            Log::warning('Availability-change notification failed', ['doctor_id' => $doctor->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Block a period (leave, conference...). Refused while confirmed appointments exist in it,
     * because silently stranding patients is worse than asking the doctor to cancel them first.
     */
    public function addTimeOff(User $doctor, CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?string $reason = null): DoctorUnavailableDate
    {
        if ($endsAt->lte($startsAt)) {
            throw new BookingRuleException('invalid_range', 'The end must be after the start.');
        }

        $clashes = Appointment::query()
            ->where('doctor_id', $doctor->id)
            ->whereIn('status', array_column(AppointmentStatus::upcoming(), 'value'))
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->count();

        if ($clashes > 0) {
            throw new BookingRuleException(
                'appointments_in_range',
                "You have {$clashes} upcoming appointment(s) in that period. Cancel or move them before blocking the time."
            );
        }

        return DoctorUnavailableDate::create([
            'doctor_id' => $doctor->id,
            'starts_at' => $startsAt->utc(),
            'ends_at' => $endsAt->utc(),
            'reason' => $reason,
        ]);
    }

    public function removeTimeOff(User $doctor, DoctorUnavailableDate $entry): void
    {
        abort_unless($entry->doctor_id === $doctor->id, 404);
        $entry->delete();
    }

    /** Convert a local (platform timezone) calendar date range into UTC instants and block it. */
    public function addTimeOffForDates(User $doctor, string $fromDate, string $toDate, ?string $reason = null): DoctorUnavailableDate
    {
        $tz = $this->settings->timezone();
        $start = CarbonImmutable::createFromFormat('Y-m-d', $fromDate, $tz)->startOfDay();
        $end = CarbonImmutable::createFromFormat('Y-m-d', $toDate, $tz)->endOfDay();

        return $this->addTimeOff($doctor, $start, $end, $reason);
    }

    // ---------------------------------------------------------------------

    private function row(User $doctor, array $row, string $type): array
    {
        return [
            'doctor_id' => $doctor->id,
            'weekday' => (int) $row['weekday'],
            'start_time' => $row['start_time'],
            'end_time' => $row['end_time'],
            'type' => $type,
        ];
    }

    private function assertNoOverlaps(array $rows, string $label): void
    {
        $byDay = collect($rows)->groupBy('weekday');

        foreach ($byDay as $dayRows) {
            $sorted = $dayRows->sortBy('start_time')->values();
            foreach ($sorted as $i => $row) {
                if ($row['end_time'] <= $row['start_time']) {
                    throw new BookingRuleException('invalid_hours', "Each {$label} entry must end after it starts.");
                }
                if ($i > 0 && $row['start_time'] < $sorted[$i - 1]['end_time']) {
                    throw new BookingRuleException('overlapping_hours', "Your {$label} contain overlapping times on the same day.");
                }
            }
        }
    }
}
