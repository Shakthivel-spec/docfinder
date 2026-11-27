<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Enums\PaymentStatus;
use App\Enums\SessionOutcome;
use App\Events\AppointmentBooked;
use App\Events\AppointmentCancelled;
use App\Events\AppointmentRescheduled;
use App\Events\AppointmentStatusChanged;
use App\Exceptions\BookingRuleException;
use App\Exceptions\SlotUnavailableException;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentTimeChange;
use App\Models\User;
use App\Models\VideoSession;
use App\Services\Availability\AvailabilityService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every write to an appointment goes through this class.
 *
 * Double-booking protection has three layers:
 *   1. the doctor's (and patient's) user row is locked FOR UPDATE at the start of the
 *      transaction, serialising concurrent bookings for the same doctor;
 *   2. availability is recomputed from the database inside that lock;
 *   3. a UNIQUE `slot_lock` column makes a duplicate start time impossible even if (1)/(2) were bypassed.
 */
class BookingService
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly SettingsService $settings,
    ) {}

    // --- booking ---------------------------------------------------------

    public function book(
        User $patient,
        User $doctor,
        CarbonInterface $startsAt,
        ConsultationMode $mode,
        ?string $note = null,
        ?string $idempotencyKey = null,
    ): Appointment {
        if ($idempotencyKey && $existing = $this->findByIdempotencyKey($patient, $idempotencyKey)) {
            // A retry of the SAME request returns the stored appointment; reusing a key for a different
            // booking is a client bug and must not silently hand back the wrong appointment.
            if ($existing->doctor_id !== $doctor->id || ! $existing->starts_at->equalTo($startsAt)) {
                throw new BookingRuleException('idempotency_key_reused', 'That request key was already used for a different booking.', 409);
            }

            return $existing;
        }

        try {
            $appointment = DB::transaction(function () use ($patient, $doctor, $startsAt, $mode, $note, $idempotencyKey) {
                // Lock FIRST so every later read in this transaction sees committed bookings.
                $this->lockUsers([$doctor->id, $patient->id]);

                $this->assertPatient($patient);
                $profile = $this->assertBookableDoctor($doctor, $mode);

                $slot = $this->availability->findBookableSlot($doctor, $startsAt, null, true);
                if (! $slot) {
                    throw new SlotUnavailableException;
                }

                $this->assertPatientFree($patient, $slot->startsAt, $slot->endsAt);

                $fee = (int) $profile->consultation_fee;
                $needsPayment = $this->settings->paymentsEnabled() && $fee > 0;

                $appointment = Appointment::create([
                    'reference' => $this->newReference(),
                    'patient_id' => $patient->id,
                    'doctor_id' => $doctor->id,
                    'hospital_id' => $doctor->hospital_id,
                    'specialty_id' => $profile->specialty_id,
                    'mode' => $mode,
                    'starts_at' => $slot->startsAt,
                    'ends_at' => $slot->endsAt,
                    'status' => $needsPayment ? AppointmentStatus::PendingPayment : AppointmentStatus::Confirmed,
                    'payment_status' => $needsPayment ? PaymentStatus::Pending : PaymentStatus::NotRequired,
                    'fee_amount' => $fee,
                    'currency' => $this->settings->currency(),
                    'duration_minutes' => (int) abs($slot->startsAt->diffInMinutes($slot->endsAt)),
                    'buffer_minutes' => $profile->buffer_minutes,
                    'patient_note' => $note,
                    'expires_at' => $needsPayment ? now()->addMinutes($this->settings->int('payment_hold_minutes')) : null,
                    'idempotency_key' => $idempotencyKey,
                    'slot_lock' => $this->slotLock($doctor->id, $slot->startsAt),
                ]);

                $this->provisionVideoSession($appointment);
                $this->recordEvent($appointment, 'created', $patient, null, $appointment->status->value);

                return $appointment;
            }, 3);
        } catch (QueryException $e) {
            throw $this->translateDuplicate($e, $patient, $idempotencyKey);
        }

        // A held, unpaid slot is not a booking yet: both parties are told once the payment is verified.
        if ($appointment->status === AppointmentStatus::Confirmed) {
            app(ReminderService::class)->sync($appointment);
            AppointmentBooked::dispatch($appointment, $patient);
        }

        return $appointment->fresh(['doctor.doctorProfile', 'patient', 'videoSession']);
    }

    // --- cancellation ----------------------------------------------------

    public function cancel(Appointment $appointment, User $actor, ?string $reason = null): Appointment
    {
        $appointment = DB::transaction(function () use ($appointment, $actor, $reason) {
            $locked = $this->lock($appointment);

            $this->assertParticipantOrAdmin($locked, $actor);

            if ($blocker = $this->cancelBlocker($locked, $actor)) {
                throw new BookingRuleException(...$blocker);
            }

            if ($actor->isDoctor() && blank($reason)) {
                throw new BookingRuleException('reason_required', 'Please provide a reason for cancelling this appointment.');
            }

            $locked->forceFill([
                'cancellation_reason' => $reason,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'payment_status' => $this->paymentStatusAfterRelease($locked, refundable: true),
            ]);

            $this->transition($locked, AppointmentStatus::Cancelled, $actor, $reason, 'cancelled');
            $this->endVideoSession($locked);

            return $locked;
        });

        AppointmentCancelled::dispatch($appointment, $actor, $reason);

        return $appointment;
    }

    // --- rescheduling ----------------------------------------------------

    /**
     * Move an appointment to a new slot with the same doctor. The new slot is validated and
     * reserved first; the old one is released only after that succeeded, in the same transaction.
     */
    /**
     * @param  bool  $delayInitiated  the assigned doctor moves the NEXT patient because a consultation ran over. Only that
     *                                 case lets a doctor reschedule, and it skips the patient-facing deadline and limit.
     */
    public function reschedule(Appointment $appointment, User $actor, CarbonInterface $newStart, bool $delayInitiated = false): Appointment
    {
        try {
            [$new, $old] = DB::transaction(function () use ($appointment, $actor, $newStart, $delayInitiated) {
                $this->lockUsers([$appointment->doctor_id, $appointment->patient_id]);
                $old = $this->lock($appointment);

                $this->assertParticipantOrAdmin($old, $actor);

                if ($actor->isDoctor() && ! $delayInitiated) {
                    throw new BookingRuleException('forbidden', 'Doctors cannot reschedule appointments. Ask the patient or an administrator.', 403);
                }

                if ($blocker = $this->rescheduleBlocker($old, $actor, $delayInitiated)) {
                    throw new BookingRuleException(...$blocker);
                }

                $doctor = User::findOrFail($old->doctor_id);
                $profile = $this->assertBookableDoctor($doctor, $old->mode);

                $slot = $this->availability->findBookableSlot($doctor, $newStart, $old->id, true);
                if (! $slot || $slot->startsAt->equalTo($old->starts_at)) {
                    throw new SlotUnavailableException;
                }

                $patient = User::findOrFail($old->patient_id);
                $this->assertPatientFree($patient, $slot->startsAt, $slot->endsAt, $old->id);

                // 1) reserve the new slot, carrying fee/payment over from the original booking
                $new = Appointment::create([
                    'reference' => $this->newReference(),
                    'patient_id' => $old->patient_id,
                    'doctor_id' => $old->doctor_id,
                    'hospital_id' => $old->hospital_id,
                    'specialty_id' => $old->specialty_id,
                    'mode' => $old->mode,
                    'starts_at' => $slot->startsAt,
                    'ends_at' => $slot->endsAt,
                    'status' => AppointmentStatus::Confirmed,
                    'payment_status' => $old->payment_status,
                    'fee_amount' => $old->fee_amount,
                    'currency' => $old->currency,
                    'duration_minutes' => (int) abs($slot->startsAt->diffInMinutes($slot->endsAt)),
                    'buffer_minutes' => $profile->buffer_minutes,
                    'patient_note' => $old->patient_note,
                    'rescheduled_from_id' => $old->id,
                    'reschedule_count' => $old->reschedule_count + 1,
                    'slot_lock' => $this->slotLock($doctor->id, $slot->startsAt),
                ]);
                $this->provisionVideoSession($new);
                $this->recordEvent($new, 'created', $actor, null, $new->status->value, "Rescheduled from {$old->reference}");

                // 2) only now release the old slot
                $this->transition($old, AppointmentStatus::Rescheduled, $actor, "Moved to {$new->reference}", 'rescheduled');
                $this->endVideoSession($old);

                return [$new, $old];
            }, 3);
        } catch (QueryException $e) {
            throw $this->translateDuplicate($e, null, null);
        }

        app(ReminderService::class)->sync($new);
        AppointmentRescheduled::dispatch($new, $old, $actor);

        return $new->fresh(['doctor.doctorProfile', 'patient', 'videoSession']);
    }

    // --- Super Admin time override -----------------------------------------

    /** @return array{0: string, 1: string}|null [code, message] when this appointment's time may not be changed by an administrator */
    public function timeOverrideBlocker(Appointment $appointment): ?array
    {
        return match ($appointment->status) {
            AppointmentStatus::Confirmed => null,
            AppointmentStatus::PendingPayment => ['awaiting_payment', 'This appointment is still awaiting payment. Wait for the payment or cancel it; the time can only be changed once it is confirmed.'],
            AppointmentStatus::InProgress => ['in_progress', 'This consultation is in progress, so its time can no longer be changed. Use the status override to close it.'],
            default => ['historical', "A {$appointment->status->label()} appointment is a historical record and is never modified. Book a new appointment instead."],
        };
    }

    /**
     * A Super Admin moves an appointment (customer-support request) to another date / start / end time, keeping the same
     * appointment and reference. Nothing is applied unless the doctor is really free for the whole new range and the
     * patient has no overlapping appointment; the old time, the new time, who did it and the remarks are kept in
     * `appointment_time_changes` and in the appointment history. Reminders are recalculated and both participants are
     * notified (in-app, e-mail, push) by the AppointmentTimeChanged event.
     *
     * @return array{appointment: Appointment, change: AppointmentTimeChange}
     */
    public function overrideTime(Appointment $appointment, User $admin, CarbonInterface $newStart, CarbonInterface $newEnd, string $remarks, ?int $supportRequestId = null, ?string $ip = null): array
    {
        if (! $admin->isSuperAdmin()) {
            throw new BookingRuleException('forbidden', 'Only a super admin can change the time of an appointment.', 403);
        }
        $remarks = trim($remarks);
        if ($remarks === '') {
            throw new BookingRuleException('reason_required', 'Please enter the remarks for this change: they are kept in the appointment history.');
        }

        $start = CarbonImmutable::instance($newStart)->utc()->setSecond(0)->setMicrosecond(0);
        $end = CarbonImmutable::instance($newEnd)->utc()->setSecond(0)->setMicrosecond(0);
        $minutes = (int) abs($start->diffInMinutes($end));
        if ($end->lte($start) || $minutes < 5 || $minutes > 240) {
            throw new BookingRuleException('invalid_duration', 'The consultation must end after it starts and last between 5 minutes and 4 hours.');
        }

        try {
            [$updated, $change] = DB::transaction(function () use ($appointment, $admin, $start, $end, $minutes, $remarks, $supportRequestId, $ip) {
                $this->lockUsers([$appointment->doctor_id, $appointment->patient_id]);
                $locked = $this->lock($appointment);

                if ($blocker = $this->timeOverrideBlocker($locked)) {
                    throw new BookingRuleException(...$blocker);
                }
                if ($start->lte(now())) {
                    throw new BookingRuleException('time_in_past', 'The new start time must be in the future.');
                }
                if ($start->equalTo($locked->starts_at) && $end->equalTo($locked->ends_at)) {
                    throw new BookingRuleException('no_change', 'That is already the time of this appointment.');
                }

                $doctor = User::findOrFail($locked->doctor_id);
                $patient = User::findOrFail($locked->patient_id);
                if (! $doctor->isActive() || ! $patient->isActive()) {
                    throw new BookingRuleException('account_inactive', 'The doctor or the patient account is not active, so the appointment cannot be moved.');
                }

                if ($issue = $this->availability->rangeIssue($doctor, $start, $end, $locked->id, true)) {
                    throw new BookingRuleException($issue[0], $issue[1], 409);
                }
                $this->assertPatientFree($patient, $start, $end, $locked->id);

                $old = ['starts_at' => $locked->starts_at->copy(), 'ends_at' => $locked->ends_at->copy(), 'minutes' => (int) $locked->duration_minutes];

                $locked->forceFill([
                    'starts_at' => $start,
                    'ends_at' => $end,
                    'duration_minutes' => $minutes,
                    'slot_lock' => $this->slotLock($locked->doctor_id, $start),
                    'time_override_count' => $locked->time_override_count + 1,
                    // Everything that belonged to the OLD time: running-late notices, an estimated start, check-ins.
                    'delay_notified_at' => null, 'overrun_notified_at' => null, 'estimated_start_at' => null,
                    'patient_checked_in_at' => null, 'doctor_checked_in_at' => null,
                ])->save();

                $change = AppointmentTimeChange::create([
                    'appointment_id' => $locked->id,
                    'changed_by' => $admin->id,
                    'old_starts_at' => $old['starts_at'], 'old_ends_at' => $old['ends_at'], 'old_duration_minutes' => $old['minutes'],
                    'new_starts_at' => $start, 'new_ends_at' => $end, 'new_duration_minutes' => $minutes,
                    'remarks' => $remarks,
                    'support_request_id' => $supportRequestId,
                    'ip_address' => $ip,
                ]);

                $tz = $this->settings->timezone();
                $fmt = fn ($a, $b) => CarbonImmutable::instance($a)->setTimezone($tz)->format('Y-m-d H:i').'–'.CarbonImmutable::instance($b)->setTimezone($tz)->format('H:i').' '.CarbonImmutable::instance($a)->setTimezone($tz)->format('T');
                $this->recordEvent($locked, 'time_overridden', $admin, $fmt($old['starts_at'], $old['ends_at']), $fmt($start, $end), $remarks);

                return [$locked, $change];
            }, 3);
        } catch (QueryException $e) {
            throw $this->translateDuplicate($e, null, null);
        }

        app(ReminderService::class)->reschedule($updated);
        \App\Events\AppointmentTimeChanged::dispatch($updated->fresh(['doctor.doctorProfile', 'patient', 'videoSession']), $change, $admin);

        return ['appointment' => $updated->fresh(['doctor.doctorProfile', 'patient', 'videoSession']), 'change' => $change];
    }

    // --- rule checks (also used by the UI/API to show or hide actions) -----

    /** @return array{0: string, 1: string}|null [error code, message] when the actor may not cancel right now */
    public function cancelBlocker(Appointment $appointment, User $actor): ?array
    {
        if (! in_array($appointment->status, [AppointmentStatus::PendingPayment, AppointmentStatus::Confirmed], true)) {
            return ['not_cancellable', "A {$appointment->status->label()} appointment can no longer be cancelled."];
        }

        if ($actor->isPatient() && $appointment->status === AppointmentStatus::Confirmed) {
            $hours = $this->settings->int('cancellation_deadline_hours');
            if (now()->greaterThan($appointment->starts_at->subHours($hours))) {
                return ['cancellation_deadline_passed', "Appointments can only be cancelled up to {$hours} hours before the start time."];
            }
        }

        return null;
    }

    /** @return array{0: string, 1: string}|null */
    public function rescheduleBlocker(Appointment $appointment, User $actor, bool $delayInitiated = false): ?array
    {
        if ($actor->isDoctor() && ! $delayInitiated) {
            return ['forbidden', 'Doctors cannot reschedule appointments. Ask the patient or an administrator.', 403];
        }

        if ($appointment->status !== AppointmentStatus::Confirmed) {
            return ['not_reschedulable', "A {$appointment->status->label()} appointment cannot be rescheduled."];
        }

        // When the doctor is running late the patient may move without the usual notice period or limit.
        if ($actor->isPatient() && $appointment->delay_notified_at === null) {
            $hours = $this->settings->int('reschedule_deadline_hours');
            if (now()->greaterThan($appointment->starts_at->subHours($hours))) {
                return ['reschedule_deadline_passed', "Appointments can only be rescheduled up to {$hours} hours before the start time."];
            }
            if ($appointment->reschedule_count >= $this->settings->int('max_reschedules')) {
                return ['reschedule_limit', 'This appointment has reached the maximum number of reschedules.'];
            }
        }

        return null;
    }

    // --- session outcome -------------------------------------------------

    public function recordOutcome(
        Appointment $appointment,
        User $actor,
        SessionOutcome $outcome,
        ?string $note = null,
        ?string $noShowReason = null,
    ): Appointment {
        $previous = null;
        $appointment = DB::transaction(function () use ($appointment, $actor, $outcome, $note, $noShowReason, &$previous) {
            $locked = $this->lock($appointment);

            if (! $actor->isAdmin() && $locked->doctor_id !== $actor->id) {
                throw new BookingRuleException('forbidden', 'Only the assigned doctor can record the session outcome.', 403);
            }

            $opensAt = $locked->starts_at->copy()->subMinutes($this->settings->int('join_minutes_before'));
            if (now()->lt($opensAt)) {
                throw new BookingRuleException('too_early', 'The outcome can only be recorded once the session time has been reached.');
            }

            // A no-show is a claim about the patient, so the appointment time must actually have come, and it
            // can't be made against a patient who joined.
            if ($outcome === SessionOutcome::NoShow) {
                if (now()->lt($locked->starts_at)) {
                    throw new BookingRuleException('too_early', 'A no-show can only be recorded once the appointment time has passed.');
                }
                if ($locked->videoSession()->whereNotNull('patient_joined_at')->exists()) {
                    throw new BookingRuleException('patient_joined', 'The patient joined this session, so it cannot be recorded as a no-show.');
                }
            }

            if ($outcome === SessionOutcome::NoShow && blank($noShowReason)) {
                throw new BookingRuleException('reason_required', 'Please provide a reason when recording a no-show.');
            }

            $locked->forceFill([
                'outcome' => $outcome,
                'session_note' => $note,
                'no_show_reason' => $outcome === SessionOutcome::NoShow ? $noShowReason : null,
                'completed_at' => now(),
            ]);

            $from = $locked->status;
            $this->transition($locked, $outcome->resultingStatus(), $actor, $noShowReason ?? $note, 'outcome_recorded');
            $this->endVideoSession($locked);
            $previous = $from;

            return $locked;
        });

        AppointmentStatusChanged::dispatch($appointment, $previous, $actor);

        return $appointment;
    }

    // --- payments (manual / future gateway) -------------------------------

    /** Admin records an offline payment for an appointment awaiting payment. */
    public function markPaid(Appointment $appointment, User $actor): Appointment
    {
        return DB::transaction(function () use ($appointment, $actor) {
            $locked = $this->lock($appointment);

            if ($locked->status !== AppointmentStatus::PendingPayment) {
                throw new BookingRuleException('not_awaiting_payment', 'This appointment is not awaiting payment.');
            }
            if ($locked->expires_at && $locked->expires_at->isPast()) {
                throw new BookingRuleException('reservation_expired', 'The reservation has expired. The slot may have been released.');
            }

            $locked->forceFill(['payment_status' => PaymentStatus::Paid, 'expires_at' => null]);
            $this->transition($locked, AppointmentStatus::Confirmed, $actor, 'Payment recorded manually', 'payment_recorded');

            $locked->payments()->create([
                'provider' => 'manual',
                'amount' => $locked->fee_amount,
                'currency' => $locked->currency,
                'status' => PaymentStatus::Paid,
                'recorded_by' => 'manual:'.$actor->id,
            ]);

            return $locked;
        });
    }

    /**
     * A payment the gateway VERIFIED as successful (server-side, never the app's word for it). Confirms the held
     * appointment. Idempotent: a second call (webhook after verify, a retry...) changes nothing.
     *
     * If the money arrives after the hold lapsed (expired/cancelled), the appointment is NOT resurrected - the slot
     * may already belong to someone else - and the payment is flagged for refund instead.
     *
     * @return array{appointment: Appointment, outcome: 'confirmed'|'already_paid'|'late'}
     */
    public function settleGatewayPayment(Appointment $appointment): array
    {
        $confirmed = false;
        $outcome = 'already_paid';

        $locked = DB::transaction(function () use ($appointment, &$confirmed, &$outcome) {
            $locked = $this->lock($appointment);

            if ($locked->status === AppointmentStatus::PendingPayment) {
                $locked->forceFill(['payment_status' => PaymentStatus::Paid, 'expires_at' => null]);
                $this->transition($locked, AppointmentStatus::Confirmed, null, 'Payment verified with the gateway', 'payment_received');
                $confirmed = true;
                $outcome = 'confirmed';
            } elseif (in_array($locked->status, [AppointmentStatus::Expired, AppointmentStatus::Cancelled], true)
                && $locked->payment_status !== PaymentStatus::Refunded) {
                $locked->forceFill(['payment_status' => PaymentStatus::RefundPending])->save();
                $this->recordEvent($locked, 'payment_late', null, null, PaymentStatus::RefundPending->value, 'Payment arrived after the reservation ended; refund required');
                $outcome = 'late';
            }

            return $locked;
        });

        if ($confirmed) {
            AppointmentBooked::dispatch($locked, $locked->patient()->first());
        }

        return ['appointment' => $locked, 'outcome' => $outcome];
    }

    /** Records that a payment ATTEMPT failed. The hold stays so the patient can retry until it expires. */
    public function noteGatewayPaymentFailed(Appointment $appointment, ?string $code = null): void
    {
        DB::transaction(function () use ($appointment, $code) {
            $locked = $this->lock($appointment);
            if ($locked->status === AppointmentStatus::PendingPayment) {
                $this->recordEvent($locked, 'payment_failed', null, null, PaymentStatus::Failed->value, $code ? "Gateway code {$code}" : 'Payment attempt failed');
            }
        });
    }

    /** Admin confirms an offline refund. Refund state lives on payment_status, never on the appointment status. */
    public function markRefunded(Appointment $appointment, User $actor): Appointment
    {
        return DB::transaction(function () use ($appointment, $actor) {
            $locked = $this->lock($appointment);

            if ($locked->payment_status !== PaymentStatus::RefundPending) {
                throw new BookingRuleException('not_refundable', 'There is no pending refund for this appointment.');
            }

            $locked->forceFill(['payment_status' => PaymentStatus::Refunded])->save();
            $locked->payments()->where('status', PaymentStatus::Paid->value)->update(['refund_status' => 'refunded']);
            $this->recordEvent($locked, 'payment_refunded', $actor, PaymentStatus::RefundPending->value, PaymentStatus::Refunded->value, 'Refund recorded manually');

            return $locked;
        });
    }

    /** The gateway reports a refund as complete (or failed): reflect it on the appointment's payment state. */
    public function settleGatewayRefund(Appointment $appointment, bool $completed): void
    {
        DB::transaction(function () use ($appointment, $completed) {
            $locked = $this->lock($appointment);
            if ($completed && $locked->payment_status === PaymentStatus::RefundPending) {
                $locked->forceFill(['payment_status' => PaymentStatus::Refunded])->save();
                $this->recordEvent($locked, 'payment_refunded', null, PaymentStatus::RefundPending->value, PaymentStatus::Refunded->value, 'Refund completed by the gateway');
            } elseif (! $completed) {
                $this->recordEvent($locked, 'refund_failed', null, null, null, 'The gateway reported the refund as failed');
            }
        });
    }

    /** Release unpaid reservations whose hold has lapsed. Returns the number expired. */
    public function expirePending(): int
    {
        $count = 0;

        Appointment::query()
            ->where('status', AppointmentStatus::PendingPayment->value)
            ->where('expires_at', '<', now())
            ->pluck('id')
            ->each(function ($id) use (&$count) {
                DB::transaction(function () use ($id, &$count) {
                    $locked = Appointment::whereKey($id)->lockForUpdate()->first();
                    if (! $locked || $locked->status !== AppointmentStatus::PendingPayment) {
                        return;
                    }
                    $locked->forceFill(['payment_status' => PaymentStatus::Failed]);
                    $this->transition($locked, AppointmentStatus::Expired, null, 'Payment hold expired', 'expired');
                    $this->endVideoSession($locked);
                    $count++;
                });
            });

        return $count;
    }

    /** How long after the booked end the doctor still has to record the outcome before the system closes the appointment. */
    public const AUTO_CLOSE_GRACE_MINUTES = 60;

    /**
     * Keeps statuses honest without anyone clicking: a video appointment left open long after its booked end is closed.
     *  - In progress, the call is over (or never reconnected) and the doctor recorded nothing -> Completed.
     *  - Confirmed and nobody ever joined the room -> No-show ("nobody joined").
     * The doctor has AUTO_CLOSE_GRACE_MINUTES after the booked end to record the real outcome first. Each change goes through the
     * normal state machine, is written to the appointment history and notifies both participants.
     *
     * @return array{completed: int, no_show: int}
     */
    public function closeFinished(): array
    {
        $result = ['completed' => 0, 'no_show' => 0];
        // Never earlier than the video room's own closing time (+30 min for the doctor to record the outcome).
        $cutoff = now()->subMinutes(max(self::AUTO_CLOSE_GRACE_MINUTES, $this->settings->int('join_grace_minutes') + 30));

        $rules = [
            [AppointmentStatus::InProgress, SessionOutcome::Completed, 'completed', 'Closed automatically: the consultation ended and no outcome was recorded.', fn ($q) => $q
                ->whereDoesntHave('videoSession', fn ($s) => $s->where('status', \App\Enums\VideoSessionStatus::Active->value))],
            [AppointmentStatus::Confirmed, SessionOutcome::NoShow, 'no_show', 'Nobody joined the video room before the appointment ended.', fn ($q) => $q
                ->whereDoesntHave('videoSession', fn ($s) => $s->whereNotNull('doctor_joined_at')->orWhereNotNull('patient_joined_at'))],
        ];

        foreach ($rules as [$from, $outcome, $counter, $note, $extra]) {
            $query = Appointment::query()->where('status', $from->value)->where('mode', ConsultationMode::Video->value)->where('ends_at', '<', $cutoff);
            $extra($query);

            $query->orderBy('id')->pluck('id')->each(function ($id) use ($from, $outcome, $counter, $note, &$result) {
                $closed = null;
                DB::transaction(function () use ($id, $from, $outcome, $note, &$closed) {
                    $locked = Appointment::whereKey($id)->lockForUpdate()->first();
                    if (! $locked || $locked->status !== $from) {
                        return; // someone recorded the outcome in the meantime
                    }
                    $locked->forceFill([
                        'outcome' => $outcome,
                        'completed_at' => now(),
                        'no_show_reason' => $outcome === SessionOutcome::NoShow ? $note : null,
                    ]);
                    $this->transition($locked, $outcome->resultingStatus(), null, $note, 'auto_closed');
                    $this->endVideoSession($locked);
                    $closed = $locked;
                });

                if ($closed) {
                    $result[$counter]++;
                    AppointmentStatusChanged::dispatch($closed, $from, null);
                }
            });
        }

        return $result;
    }

    /** Administrator status override. Still bound by the allowed-transition rules, and audited by the caller. */
    public function adminSetStatus(Appointment $appointment, User $admin, AppointmentStatus $status, string $reason): Appointment
    {
        $old = $appointment->status;

        // Enforced here, not just hidden in the UI. Cancelling and rescheduling have their own rules and
        // actions, and confirming a held slot is a payment decision (markPaid, behind manage_payments).
        if (in_array($status, [AppointmentStatus::Cancelled, AppointmentStatus::Rescheduled, AppointmentStatus::PendingPayment], true)) {
            throw new BookingRuleException('override_not_allowed', 'Use the cancel or reschedule action for that change.');
        }
        if ($old === AppointmentStatus::PendingPayment && $status === AppointmentStatus::Confirmed) {
            throw new BookingRuleException('override_not_allowed', 'Record the payment to confirm a held appointment.');
        }

        $appointment = DB::transaction(function () use ($appointment, $admin, $status, $reason) {
            $locked = $this->lock($appointment);

            if ($status === AppointmentStatus::Expired) {
                $locked->forceFill(['payment_status' => PaymentStatus::Failed]);
            }

            if ($status === AppointmentStatus::Cancelled) {
                $locked->forceFill([
                    'cancellation_reason' => $reason,
                    'cancelled_by' => $admin->id,
                    'cancelled_at' => now(),
                    'payment_status' => $this->paymentStatusAfterRelease($locked, refundable: true),
                ]);
            }

            $this->transition($locked, $status, $admin, $reason, 'admin_override');
            if (! $status->holdsSlot()) {
                $this->endVideoSession($locked);
            }

            return $locked;
        });

        if ($status === AppointmentStatus::Cancelled) {
            AppointmentCancelled::dispatch($appointment, $admin, $reason);
        } else {
            AppointmentStatusChanged::dispatch($appointment, $old, $admin);
        }

        return $appointment;
    }

    // --- internals -------------------------------------------------------

    /**
     * Change status through the state machine, maintain the slot lock and log the event.
     * Must run inside a transaction on a locked appointment.
     */
    public function transition(
        Appointment $appointment,
        AppointmentStatus $to,
        ?User $actor,
        ?string $note = null,
        string $eventType = 'status_changed',
    ): void {
        $from = $appointment->status;
        $from->assertCanTransitionTo($to);

        $appointment->forceFill([
            'status' => $to,
            'slot_lock' => $to->holdsSlot() ? $appointment->slot_lock : null,
        ])->save();

        $this->recordEvent($appointment, $eventType, $actor, $from->value, $to->value, $note);
        app(ReminderService::class)->sync($appointment);
    }

    public function recordEvent(
        Appointment $appointment,
        string $type,
        ?User $actor,
        ?string $old = null,
        ?string $new = null,
        ?string $note = null,
    ): AppointmentEvent {
        return $appointment->events()->create([
            'actor_id' => $actor?->id,
            'event_type' => $type,
            'old_value' => $old,
            'new_value' => $new,
            'note' => $note,
        ]);
    }

    private function lock(Appointment $appointment): Appointment
    {
        return Appointment::whereKey($appointment->getKey())->lockForUpdate()->firstOrFail();
    }

    /** Lock user rows in id order so concurrent transactions cannot deadlock each other. */
    private function lockUsers(array $ids): void
    {
        $ids = collect($ids)->unique()->sort()->values()->all();
        DB::table('users')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
    }

    private function assertPatient(User $patient): void
    {
        // Anyone can type any address at sign-up: bookings (and the emails they trigger) need a proven one.
        if ($patient->isPatient() && $patient->email_verified_at === null) {
            throw new BookingRuleException('email_unverified', 'Please verify your email address before booking. We sent you a code.', 403);
        }

        if (! $patient->isPatient() || ! $patient->isActive()) {
            throw new BookingRuleException('forbidden', 'Only active patient accounts can book appointments.', 403);
        }
    }

    private function assertBookableDoctor(User $doctor, ConsultationMode $mode): \App\Models\DoctorProfile
    {
        $profile = $doctor->doctorProfile()->with('specialty')->first();

        if (! $doctor->isDoctor() || ! $doctor->isActive() || ! $profile
            || $profile->approval_status !== 'approved' || ! $profile->specialty?->isActive()) {
            throw new BookingRuleException('doctor_unavailable', 'This doctor is not currently accepting appointments.');
        }

        if ($doctor->hospital_id && ! $doctor->hospital()->first()?->isActive()) {
            throw new BookingRuleException('hospital_unavailable', 'This hospital is not currently accepting appointments.');
        }

        if (! in_array($mode->value, $this->settings->enabledModes(), true) || ! $profile->offersMode($mode)) {
            throw new BookingRuleException('mode_unavailable', "{$mode->label()} is not available for this doctor.");
        }

        return $profile;
    }

    private function assertPatientFree(User $patient, CarbonImmutable $start, CarbonImmutable $end, ?int $ignoreId = null): void
    {
        $clash = Appointment::query()
            ->where('patient_id', $patient->id)
            ->whereIn('status', array_column(AppointmentStatus::slotHolding(), 'value'))
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->lockForUpdate()
            ->exists();

        if ($clash) {
            throw new BookingRuleException('patient_conflict', 'You already have an appointment that overlaps with this time.', 409);
        }
    }

    private function assertParticipantOrAdmin(Appointment $appointment, User $actor): void
    {
        $ok = $actor->isAdmin()
            || $appointment->patient_id === $actor->id
            || $appointment->doctor_id === $actor->id;

        if (! $ok) {
            throw new BookingRuleException('forbidden', 'You are not allowed to modify this appointment.', 403);
        }
    }

    private function paymentStatusAfterRelease(Appointment $appointment, bool $refundable): PaymentStatus
    {
        return match ($appointment->payment_status) {
            PaymentStatus::Paid => $refundable ? PaymentStatus::RefundPending : PaymentStatus::Paid,
            PaymentStatus::Pending => PaymentStatus::Failed,
            default => $appointment->payment_status,
        };
    }

    private function provisionVideoSession(Appointment $appointment): void
    {
        if (! $appointment->mode->usesVideoRoom()) {
            return;
        }

        VideoSession::create([
            'appointment_id' => $appointment->id,
            'provider' => config('doctorapp.video.provider'),
            // Unpredictable and not derived from any id, so rooms cannot be guessed.
            'provider_room_id' => 'room_'.bin2hex(random_bytes(16)),
            'status' => 'scheduled',
        ]);
    }

    private function endVideoSession(Appointment $appointment): void
    {
        $session = $appointment->videoSession()->first();
        if ($session && $session->status->value !== 'ended') {
            $session->forceFill([
                'status' => 'ended',
                'ended_at' => now(),
                'duration_seconds' => $session->started_at ? (int) abs($session->started_at->diffInSeconds(now())) : null,
            ])->save();
        }
    }

    private function findByIdempotencyKey(User $patient, string $key): ?Appointment
    {
        return Appointment::query()
            ->where('patient_id', $patient->id)
            ->where('idempotency_key', $key)
            ->first();
    }

    private function slotLock(int $doctorId, CarbonInterface $start): string
    {
        return $doctorId.':'.CarbonImmutable::instance($start)->utc()->format('YmdHi');
    }

    private function newReference(): string
    {
        do {
            $reference = 'DA-'.Str::upper(Str::random(8));
        } while (Appointment::withTrashed()->where('reference', $reference)->exists());

        return $reference;
    }

    /**
     * A duplicate-key error means another request won the race for the slot, or this is a
     * retry of an already-processed idempotent request.
     */
    private function translateDuplicate(QueryException $e, ?User $patient, ?string $idempotencyKey): \Throwable
    {
        if (($e->errorInfo[1] ?? null) === 1062) {
            if ($patient && $idempotencyKey && str_contains($e->getMessage(), 'idempotency_key')
                && $this->findByIdempotencyKey($patient, $idempotencyKey)) {
                // Surface as a clean conflict; the caller will retry and receive the stored appointment.
                return new BookingRuleException('duplicate_request', 'This request is already being processed. Please retry.', 409);
            }

            return new SlotUnavailableException;
        }

        return $e;
    }
}
