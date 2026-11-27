<?php

namespace App\Services\Availability;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\DoctorAvailability;
use App\Models\DoctorUnavailableDate;
use App\Models\User;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The single source of truth for "which times can this doctor be booked?".
 * The web portals, the REST API and BookingService all go through here, so the
 * frontend never decides availability on its own.
 */
class AvailabilityService
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * Grid slots for one local calendar day.
     *
     * @param  int|null  $ignoreAppointmentId  appointment to treat as absent (used when rescheduling)
     * @param  bool  $lock  take row locks on the conflicting appointments (call inside a transaction)
     * @return Collection<int, Slot>
     */
    public function slotsForDate(
        User $doctor,
        CarbonInterface|string $date,
        ?int $ignoreAppointmentId = null,
        bool $lock = false,
    ): Collection {
        $tz = $this->settings->timezone();
        $day = $this->localDay($date, $tz);

        $context = $this->loadContext($doctor, $day->startOfDay(), $day->endOfDay(), $ignoreAppointmentId, $lock);

        return $this->buildSlots($context, $day);
    }

    /** The consultation length (minutes) used for this doctor's slots, bookings and appointment end times: the single source of truth. */
    public function durationFor(User $doctor): int
    {
        return (int) ($doctor->doctorProfile()->value('duration_minutes') ?: $this->settings->int('default_duration_minutes'));
    }

    /**
     * Upcoming dates with at least one bookable slot.
     *
     * @return list<array{date: string, weekday: string, available_slots: int}>
     */
    public function availableDates(User $doctor, ?int $days = null, ?int $ignoreAppointmentId = null): array
    {
        $tz = $this->settings->timezone();
        $days ??= $this->settings->int('advance_booking_days');

        $first = CarbonImmutable::now($tz)->startOfDay();
        $last = $first->addDays($days);

        $context = $this->loadContext($doctor, $first, $last->endOfDay(), $ignoreAppointmentId);

        $dates = [];
        for ($day = $first; $day->lte($last); $day = $day->addDay()) {
            $count = $this->buildSlots($context, $day)->filter->isAvailable()->count();
            if ($count > 0) {
                $dates[] = [
                    'date' => $day->toDateString(),
                    'weekday' => $day->format('D'),
                    'available_slots' => $count,
                ];
            }
        }

        return $dates;
    }

    /**
     * Authoritative check used inside the booking transaction: is $startsAt exactly
     * one of the doctor's currently bookable grid slots?
     */
    public function findBookableSlot(
        User $doctor,
        CarbonInterface $startsAt,
        ?int $ignoreAppointmentId = null,
        bool $lock = false,
    ): ?Slot {
        $tz = $this->settings->timezone();
        $local = CarbonImmutable::instance($startsAt)->setTimezone($tz);

        return $this->slotsForDate($doctor, $local, $ignoreAppointmentId, $lock)
            ->first(fn (Slot $slot) => $slot->isAvailable() && $slot->startsAt->equalTo($startsAt));
    }

    /**
     * Can the doctor take an appointment over exactly [start, end)? The check an administrator's time override needs, where the
     * length may differ from the doctor's usual slot: the whole range must sit inside ONE working window of that weekday, clear
     * of breaks and time off, and clear of every other booking (with each booking's trailing buffer).
     * Minimum notice and the booking horizon are patient-facing rules and are NOT applied here.
     *
     * @return array{0: string, 1: string}|null [code, message] for the first problem, null when the doctor is free
     */
    public function rangeIssue(User $doctor, CarbonInterface $start, CarbonInterface $end, ?int $ignoreAppointmentId = null, bool $lock = false): ?array
    {
        $tz = $this->settings->timezone();
        $from = CarbonImmutable::instance($start)->utc();
        $to = CarbonImmutable::instance($end)->utc();
        $day = $from->setTimezone($tz)->startOfDay();

        if ($to->lte($from)) {
            return ['invalid_range', 'The end time must be after the start time.'];
        }
        if ($to->gt($day->addDay())) {
            return ['outside_hours', 'An appointment cannot run past midnight.'];
        }

        $ctx = $this->loadContext($doctor, $day, $day->endOfDay(), $ignoreAppointmentId, $lock);
        $weekday = $day->dayOfWeek;
        $label = $from->setTimezone($tz)->format('D, j M g:i A').' – '.$to->setTimezone($tz)->format('g:i A');

        $inside = $ctx['work']->where('weekday', $weekday)->contains(fn (DoctorAvailability $w) => $this->at($day, $w->startHm(), $tz)->lte($from)
            && $this->at($day, $w->endHm(), $tz)->gte($to));
        if (! $inside) {
            return ['outside_hours', "The doctor is not working during {$label} (outside the working hours set for that day)."];
        }
        if ($ctx['breaks']->where('weekday', $weekday)->contains(fn (DoctorAvailability $b) => $this->overlaps($from, $to, $this->at($day, $b->startHm(), $tz), $this->at($day, $b->endHm(), $tz)))) {
            return ['doctor_break', "The doctor has a break during {$label}."];
        }
        if ($ctx['leave']->contains(fn ($l) => $this->overlaps($from, $to, CarbonImmutable::instance($l->starts_at), CarbonImmutable::instance($l->ends_at)))) {
            return ['doctor_time_off', "The doctor is on leave during {$label}."];
        }
        if ($this->conflictsWithBooked($ctx['booked'], $from, $to, (int) $ctx['buffer'])) {
            return ['doctor_conflict', "The doctor already has another appointment that overlaps {$label}."];
        }

        return null;
    }

    // ---------------------------------------------------------------------

    private function localDay(CarbonInterface|string $date, string $tz): CarbonImmutable
    {
        return $date instanceof CarbonInterface
            ? CarbonImmutable::instance($date)->setTimezone($tz)->startOfDay()
            : CarbonImmutable::createFromFormat('Y-m-d', $date, $tz)->startOfDay();
    }

    /**
     * Load everything needed to generate slots in a few queries.
     *
     * @return array{doctor: User, duration: int, buffer: int, work: Collection, breaks: Collection, leave: Collection, booked: Collection}
     */
    private function loadContext(
        User $doctor,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $ignoreAppointmentId,
        bool $lock = false,
    ): array {
        $profile = $doctor->doctorProfile()->first();

        $duration = $this->durationFor($doctor);
        $buffer = (int) ($profile?->buffer_minutes ?? 0);

        $availability = DoctorAvailability::query()->where('doctor_id', $doctor->id)->get();

        $leave = DoctorUnavailableDate::query()
            ->where('doctor_id', $doctor->id)
            ->where('ends_at', '>', $from->utc())
            ->where('starts_at', '<', $to->utc())
            ->get();

        // Pad the window so an appointment on the adjacent day whose buffer spills over is seen.
        $query = Appointment::query()
            ->where('doctor_id', $doctor->id)
            ->whereIn('status', array_column(AppointmentStatus::slotHolding(), 'value'))
            ->where('starts_at', '<', $to->utc()->addHours(12))
            ->where('ends_at', '>', $from->utc()->subHours(12))
            ->where(function ($q) {
                // An unpaid reservation past its expiry no longer blocks the slot.
                $q->where('status', '!=', AppointmentStatus::PendingPayment->value)
                    ->orWhereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });

        if ($ignoreAppointmentId) {
            $query->where('id', '!=', $ignoreAppointmentId);
        }

        if ($lock) {
            $query->lockForUpdate();
        }

        return [
            'doctor' => $doctor,
            'duration' => $duration,
            'buffer' => $buffer,
            'work' => $availability->where('type', DoctorAvailability::WORK)->values(),
            'breaks' => $availability->where('type', DoctorAvailability::BREAK)->values(),
            'leave' => $leave,
            'booked' => $query->get(['id', 'starts_at', 'ends_at', 'buffer_minutes']),
        ];
    }

    /**
     * @return Collection<int, Slot>
     */
    private function buildSlots(array $ctx, CarbonImmutable $day): Collection
    {
        $tz = $this->settings->timezone();
        $weekday = $day->dayOfWeek; // 0 = Sunday

        $duration = $ctx['duration'];
        $buffer = $ctx['buffer'];
        $step = max(1, $duration + $buffer);

        $now = CarbonImmutable::now();
        $earliest = $now->addMinutes($this->settings->int('min_notice_minutes'));
        $latest = CarbonImmutable::now($tz)->startOfDay()
            ->addDays($this->settings->int('advance_booking_days') + 1);

        $breaks = $ctx['breaks']->where('weekday', $weekday)->map(fn (DoctorAvailability $b) => [
            $this->at($day, $b->startHm(), $tz),
            $this->at($day, $b->endHm(), $tz),
        ]);

        $slots = collect();

        foreach ($ctx['work']->where('weekday', $weekday)->sortBy('start_time') as $window) {
            $windowStart = $this->at($day, $window->startHm(), $tz);
            $windowEnd = $this->at($day, $window->endHm(), $tz);

            for ($start = $windowStart; $start->addMinutes($duration)->lte($windowEnd); $start = $start->addMinutes($step)) {
                $end = $start->addMinutes($duration);

                // Breaks and doctor leave remove the slot entirely (it is not shown).
                if ($breaks->contains(fn ($b) => $this->overlaps($start, $end, $b[0], $b[1]))) {
                    continue;
                }
                if ($ctx['leave']->contains(fn ($l) => $this->overlaps($start, $end, CarbonImmutable::instance($l->starts_at), CarbonImmutable::instance($l->ends_at)))) {
                    continue;
                }

                $state = Slot::AVAILABLE;

                if ($start->lt($earliest) || $start->gte($latest)) {
                    $state = Slot::UNAVAILABLE;
                } elseif ($this->conflictsWithBooked($ctx['booked'], $start, $end, $buffer)) {
                    $state = Slot::BOOKED;
                }

                $slots->push(new Slot($start, $end, $state));
            }
        }

        // Overlapping work windows could produce duplicate starts; keep the first of each.
        return $slots->unique(fn (Slot $s) => $s->startsAt->timestamp)->sortBy(fn (Slot $s) => $s->startsAt->timestamp)->values();
    }

    private function conflictsWithBooked(Collection $booked, CarbonImmutable $start, CarbonImmutable $end, int $buffer): bool
    {
        return $booked->contains(function (Appointment $existing) use ($start, $end, $buffer) {
            $exStart = CarbonImmutable::instance($existing->starts_at);
            $exEnd = CarbonImmutable::instance($existing->ends_at);
            $exBuffer = max((int) $existing->buffer_minutes, $buffer);

            // Each appointment occupies its time plus a trailing buffer.
            return $start->lt($exEnd->addMinutes($exBuffer)) && $exStart->lt($end->addMinutes($buffer));
        });
    }

    /** Wall-clock "HH:MM" on a local day -> UTC instant. */
    private function at(CarbonImmutable $day, string $hm, string $tz): CarbonImmutable
    {
        [$h, $m] = array_map('intval', explode(':', $hm));

        return CarbonImmutable::create($day->year, $day->month, $day->day, $h, $m, 0, $tz)->utc();
    }

    private function overlaps(CarbonImmutable $aStart, CarbonImmutable $aEnd, CarbonImmutable $bStart, CarbonImmutable $bEnd): bool
    {
        return $aStart->lt($bEnd) && $bStart->lt($aEnd);
    }
}
