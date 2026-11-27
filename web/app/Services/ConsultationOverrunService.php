<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\VideoSessionStatus;
use App\Exceptions\BookingRuleException;
use App\Models\Appointment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * What happens when a consultation runs past its booked time.
 *
 * Status model (appointment status and call status stay separate):
 *   appointment: confirmed -> in_progress -> completed | no_show   (overdue is DERIVED: in_progress AND now > ends_at)
 *   call:        scheduled -> active -> ended
 *
 * Nothing here cuts a call or moves anyone automatically. At the booked end the DOCTOR is warned; once the next slot has
 * begun the NEXT patient is told, and the doctor chooses: continue (with an estimate), complete, or move the next patient.
 * Moving a patient is always an explicit doctor action, audited on the appointment's timeline.
 */
class ConsultationOverrunService
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly Notifier $notifier,
        private readonly AuditService $audit,
    ) {}

    public function isOverdue(Appointment $a): bool
    {
        return $a->status === AppointmentStatus::InProgress && now()->gt($a->ends_at);
    }

    /** The doctor's next confirmed appointment after this one. */
    public function nextAppointment(Appointment $a): ?Appointment
    {
        return Appointment::query()
            ->where('doctor_id', $a->doctor_id)->where('id', '!=', $a->id)
            ->whereIn('status', [AppointmentStatus::Confirmed->value, AppointmentStatus::InProgress->value])
            ->where('starts_at', '>=', $a->ends_at)
            ->orderBy('starts_at')->with(['patient', 'videoSession'])->first();
    }

    /**
     * Everything the doctor's overdue panel needs.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Appointment $a): array
    {
        $next = $this->nextAppointment($a);
        $session = $a->videoSession;

        return [
            'appointment_id' => $a->id,
            'status' => $a->status->value,
            'call_status' => $session?->status->value,
            'ends_at' => $a->ends_at->utc()->toIso8601String(),
            'overdue' => $this->isOverdue($a),
            'minutes_over' => $this->isOverdue($a) ? (int) ceil($a->ends_at->diffInSeconds(now()) / 60) : 0,
            'seconds_remaining' => max(0, (int) now()->diffInSeconds($a->ends_at, false)),
            'next' => $next ? [
                'appointment_id' => $next->id,
                'starts_at' => $next->starts_at->utc()->toIso8601String(),
                'minutes_until_start' => (int) round(now()->diffInSeconds($next->starts_at, false) / 60),
                'patient_name' => $next->patient->name,
                // The patient is in the waiting room: they joined the room and have not left.
                'waiting' => $next->videoSession?->patient_joined_at !== null && $next->videoSession?->patient_left_at === null
                    && $next->videoSession?->status !== VideoSessionStatus::Ended,
                'delay_minutes' => $next->delay_minutes,
                'estimated_start_at' => $next->estimated_start_at?->utc()->toIso8601String(),
                'delay_notified' => $next->delay_notified_at !== null,
            ] : null,
            'actions' => ['continue', 'complete', 'reschedule_next'],
        ];
    }

    // --- scheduler ---------------------------------------------------------------

    /**
     * Called every minute. Idempotent: each stage is stamped on the appointment so nobody is warned twice.
     *
     * @return array{warned: int, delayed: int}
     */
    public function monitor(): array
    {
        $warned = $delayed = 0;

        // Stage 1: the booked time is up and the consultation is still going.
        Appointment::query()->where('status', AppointmentStatus::InProgress->value)
            ->where('ends_at', '<=', now())->whereNull('overrun_notified_at')->orderBy('id')->limit(200)->get()
            ->each(function (Appointment $a) use (&$warned) {
                if (! $this->stamp($a, 'overrun_notified_at')) {
                    return;
                }
                $next = $this->nextAppointment($a);
                $this->bookings->recordEvent($a, 'duration_expired', null, null, null, 'The booked time ended while the consultation is still in progress');
                $when = $next ? ' The next patient is booked for '.$next->startsAtFor(null)->setTimezone(app(SettingsService::class)->timezone())->format('g:i A').'.' : '';

                $this->notifier->send($a->doctor, 'consultation_overdue', 'Consultation time is up',
                    'Your booked time has ended. You can continue or complete the consultation.'.$when,
                    ['route' => "/doctor/appointment/{$a->id}", 'appointment_id' => $a->id], "overdue:{$a->id}");
                $this->notifier->send($this->notifier->hospitalAdmins($a->hospital_id), 'admin_consultation_overdue', 'Consultation running over',
                    "Appointment {$a->reference} has passed its booked time.", ['route' => "/admin/appointments/{$a->id}", 'appointment_id' => $a->id], "admin_overdue:{$a->id}");
                $warned++;
            });

        // Stage 2: still overdue and the next patient's slot has begun - tell them.
        Appointment::query()->where('status', AppointmentStatus::InProgress->value)
            ->whereNotNull('overrun_notified_at')->where('ends_at', '<=', now())->orderBy('id')->limit(200)->get()
            ->each(function (Appointment $a) use (&$delayed) {
                $next = $this->nextAppointment($a);
                if (! $next || $next->delay_notified_at !== null || now()->lt($next->starts_at)) {
                    return;
                }
                $minutes = max(1, (int) ceil($next->starts_at->diffInSeconds(now()) / 60));
                $this->announceDelay($next, $minutes, null);
                $this->notifier->send($a->doctor, 'next_patient_waiting', 'Next patient is waiting',
                    "{$next->patient->name}'s slot has started. Continue, complete, or move them to another time.",
                    ['route' => "/doctor/appointment/{$a->id}", 'appointment_id' => $a->id], "next_waiting:{$next->id}");
                $delayed++;
            });

        return ['warned' => $warned, 'delayed' => $delayed];
    }

    /** Sets a one-time timestamp atomically; false when another run got there first. */
    private function stamp(Appointment $a, string $column): bool
    {
        return Appointment::whereKey($a->id)->whereNull($column)->update([$column => now()]) === 1;
    }

    private function announceDelay(Appointment $next, int $delayMinutes, ?CarbonInterface $estimate): void
    {
        $next->forceFill(['delay_notified_at' => $next->delay_notified_at ?? now(), 'delay_minutes' => $delayMinutes, 'estimated_start_at' => $estimate])->save();
        $this->bookings->recordEvent($next, 'doctor_delayed', null, null, null, "The doctor is running about {$delayMinutes} min late");

        $eta = $estimate ? ' You should be seen around '.CarbonImmutable::instance($estimate)->setTimezone($next->patient->displayTimezone())->format('g:i A').'.' : '';
        $this->notifier->send($next->patient, 'doctor_delayed', 'Your doctor is running late',
            "The previous consultation is taking longer than planned.{$eta} You can wait or choose another time.",
            ['route' => "/patient/appointment/{$next->id}", 'appointment_id' => $next->id, 'delay_minutes' => $delayMinutes], "delay:{$next->id}:{$delayMinutes}");
    }

    // --- doctor actions ----------------------------------------------------------

    /** The doctor keeps going and tells the waiting patient roughly how long. */
    public function continueConsultation(Appointment $a, User $doctor, int $extraMinutes): array
    {
        $this->assertDoctorOwns($a, $doctor);
        if ($a->status !== AppointmentStatus::InProgress) {
            throw new BookingRuleException('not_in_progress', 'This consultation is not in progress.');
        }
        if ($extraMinutes < 5 || $extraMinutes > 60) {
            throw new BookingRuleException('invalid_extension', 'Choose between 5 and 60 minutes.');
        }

        $estimate = CarbonImmutable::now()->addMinutes($extraMinutes);
        $this->bookings->recordEvent($a, 'overrun_continued', $doctor, null, null, "Doctor continues for about {$extraMinutes} more minutes");

        if ($next = $this->nextAppointment($a)) {
            $delay = max(1, (int) ceil($next->starts_at->diffInSeconds($estimate, false) / 60));
            $this->announceDelay($next, $delay, $estimate);
        }

        return $this->snapshot($a->refresh());
    }

    /**
     * Moves the doctor's next patient to a new slot. The doctor (or an admin on their behalf) authorises it by calling
     * this; the patient is notified and the change is on both timelines. It never happens on its own.
     */
    public function rescheduleNext(Appointment $a, User $doctor, CarbonInterface $newStart): Appointment
    {
        $this->assertDoctorOwns($a, $doctor);
        $next = $this->nextAppointment($a) ?? throw new BookingRuleException('no_next_appointment', 'There is no next appointment to move.');

        $new = $this->bookings->reschedule($next, $doctor, $newStart, delayInitiated: true);

        $this->bookings->recordEvent($a, 'overrun_next_rescheduled', $doctor, null, null, "Next appointment {$next->reference} moved to {$new->reference}");
        $this->audit->record('appointment.rescheduled_for_overrun', $new, ['from' => $next->reference], ['to' => $new->reference], $doctor);

        return $new;
    }

    private function assertDoctorOwns(Appointment $a, User $doctor): void
    {
        if ($a->doctor_id !== $doctor->id) {
            throw new BookingRuleException('forbidden', 'Only the assigned doctor can do this.', 403);
        }
    }
}
