<?php

namespace Tests\Feature\Booking;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Enums\PaymentStatus;
use App\Enums\SessionOutcome;
use App\Events\AppointmentBooked;
use App\Events\AppointmentCancelled;
use App\Events\AppointmentRescheduled;
use App\Exceptions\BookingRuleException;
use App\Exceptions\SlotUnavailableException;
use App\Models\Appointment;
use App\Services\BookingService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class BookingServiceTest extends TestCase
{
    use RefreshDatabase;

    private BookingService $bookings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bookings = app(BookingService::class);
    }

    private function book($patient, $doctor, $start, ?string $key = null): Appointment
    {
        return $this->bookings->book($patient, $doctor, $start, ConsultationMode::Video, null, $key);
    }

    public function test_booking_confirms_snapshots_fee_and_provisions_a_private_video_room(): void
    {
        Event::fake([AppointmentBooked::class]);
        $doctor = $this->doctor(['consultation_fee' => 750, 'duration_minutes' => 30]);
        $patient = $this->patient();

        $a = $this->book($patient, $doctor, $this->slot(3, '10:00'));

        $this->assertSame(AppointmentStatus::Confirmed, $a->status);
        $this->assertSame(PaymentStatus::NotRequired, $a->payment_status);
        $this->assertSame(750, $a->fee_amount);
        $this->assertSame(30, $a->duration_minutes);
        $this->assertTrue($a->ends_at->equalTo($a->starts_at->addMinutes(30)));
        $this->assertMatchesRegularExpression('/^DA-[A-Z0-9]{8}$/', $a->reference);
        $this->assertStringStartsWith('room_', $a->videoSession->provider_room_id);
        $this->assertSame(37, strlen($a->videoSession->provider_room_id)); // room_ + 32 hex
        $this->assertSame('created', $a->events->first()->event_type);
        Event::assertDispatched(AppointmentBooked::class);

        // Later fee changes never rewrite history.
        $doctor->doctorProfile->update(['consultation_fee' => 9999]);
        $this->assertSame(750, $a->fresh()->fee_amount);
    }

    public function test_same_slot_cannot_be_booked_twice(): void
    {
        $doctor = $this->doctor();
        $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));

        $this->expectException(SlotUnavailableException::class);
        $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));
    }

    public function test_only_one_of_many_attempts_for_a_slot_succeeds(): void
    {
        $doctor = $this->doctor();
        $start = $this->slot(3, '11:00');
        $won = 0;
        $rejected = 0;

        foreach (range(1, 6) as $i) {
            try {
                $this->book($this->patient(), $doctor, $start);
                $won++;
            } catch (SlotUnavailableException) {
                $rejected++;
            }
        }

        $this->assertSame([1, 5], [$won, $rejected]);
        $this->assertSame(1, Appointment::where('doctor_id', $doctor->id)->count());
    }

    public function test_times_that_are_not_on_the_slot_grid_are_rejected(): void
    {
        $doctor = $this->doctor();

        $this->expectException(SlotUnavailableException::class);
        $this->book($this->patient(), $doctor, $this->slot(3, '10:10')); // between grid points
    }

    public function test_break_leave_and_out_of_hours_times_are_rejected(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();

        foreach (['13:00', '08:30', '17:00', '22:00'] as $time) {
            try {
                $this->book($patient, $doctor, $this->slot(3, $time));
                $this->fail("{$time} should not be bookable");
            } catch (SlotUnavailableException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_buffer_blocks_the_next_slot_after_a_booking(): void
    {
        $doctor = $this->doctor(['duration_minutes' => 30, 'buffer_minutes' => 15]);
        $this->book($this->patient(), $doctor, $this->slot(3, '09:00')); // occupies 09:00-09:30 + 15m buffer

        // 09:45 is the next grid slot and is free.
        $a = $this->book($this->patient(), $doctor, $this->slot(3, '09:45'));
        $this->assertSame(AppointmentStatus::Confirmed, $a->status);

        // A 09:30 start is off the grid (step = 45m) and therefore not bookable.
        $this->expectException(SlotUnavailableException::class);
        $this->book($this->patient(), $doctor, $this->slot(3, '09:30'));
    }

    public function test_changing_duration_does_not_let_a_new_slot_overlap_an_existing_booking(): void
    {
        $doctor = $this->doctor(['duration_minutes' => 30]);
        $this->book($this->patient(), $doctor, $this->slot(3, '10:00')); // 10:00-10:30

        // Doctor moves to 60-minute sessions: the 09:30 slot (09:30-10:30) now overlaps the booking.
        $doctor->doctorProfile->update(['duration_minutes' => 60]);

        $this->expectException(SlotUnavailableException::class);
        $this->book($this->patient(), $doctor->fresh(), $this->slot(3, '09:30'));
    }

    public function test_a_patient_cannot_hold_two_overlapping_appointments(): void
    {
        $patient = $this->patient();
        $this->book($patient, $this->doctor(), $this->slot(3, '10:00'));

        try {
            $this->book($patient, $this->doctor(), $this->slot(3, '10:00'));
            $this->fail('Expected a conflict');
        } catch (BookingRuleException $e) {
            $this->assertSame('patient_conflict', $e->errorCode);
        }
    }

    public function test_idempotent_retry_returns_the_same_appointment(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();

        $first = $this->book($patient, $doctor, $this->slot(3, '10:00'), 'retry-key-1');
        $second = $this->book($patient, $doctor, $this->slot(3, '10:00'), 'retry-key-1');

        $this->assertTrue($first->is($second));
        $this->assertSame(1, Appointment::count());
    }

    public function test_reusing_an_idempotency_key_for_a_different_booking_is_rejected(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $this->book($patient, $doctor, $this->slot(3, '10:00'), 'same-key');

        try {
            $this->book($patient, $doctor, $this->slot(4, '11:00'), 'same-key');
            $this->fail('a reused key must not return the earlier appointment as if it were the new one');
        } catch (BookingRuleException $e) {
            $this->assertSame('idempotency_key_reused', $e->errorCode);
        }
        $this->assertSame(1, Appointment::count());
    }

    public function test_a_no_show_cannot_be_recorded_before_the_appointment_time(): void
    {
        $doctor = $this->doctor();
        $a = $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));
        CarbonImmutable::setTestNow($this->slot(3, '09:55')); // inside the join window, before the start

        try {
            $this->bookings->recordOutcome($a, $doctor, SessionOutcome::NoShow, null, 'Did not join');
            $this->fail('too early for a no-show');
        } catch (BookingRuleException $e) {
            $this->assertSame('too_early', $e->errorCode);
        }
    }

    public function test_a_no_show_cannot_be_recorded_against_a_patient_who_joined(): void
    {
        $doctor = $this->doctor();
        $a = $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));
        $a->videoSession->forceFill(['patient_joined_at' => $this->slot(3, '10:02')])->save();
        CarbonImmutable::setTestNow($this->slot(3, '10:20'));

        try {
            $this->bookings->recordOutcome($a->fresh(), $doctor, SessionOutcome::NoShow, null, 'Did not join');
            $this->fail('the patient was there');
        } catch (BookingRuleException $e) {
            $this->assertSame('patient_joined', $e->errorCode);
        }
        $this->assertSame(AppointmentStatus::Confirmed, $a->fresh()->status);
    }

    public function test_admin_overrides_cannot_cancel_reschedule_or_confirm_unpaid_holds(): void
    {
        $a = $this->book($this->patient(), $this->doctor(), $this->slot(3, '10:00'));
        $admin = $this->admin();

        foreach ([AppointmentStatus::Cancelled, AppointmentStatus::Rescheduled, AppointmentStatus::PendingPayment] as $blocked) {
            try {
                $this->bookings->adminSetStatus($a->fresh(), $admin, $blocked, 'by hand');
                $this->fail("{$blocked->value} must go through its own action");
            } catch (BookingRuleException $e) {
                $this->assertSame('override_not_allowed', $e->errorCode);
            }
        }

        $a->forceFill(['status' => AppointmentStatus::PendingPayment, 'payment_status' => PaymentStatus::Pending])->save();
        try {
            $this->bookings->adminSetStatus($a->fresh(), $admin, AppointmentStatus::Confirmed, 'skip payment');
            $this->fail('confirming a held slot is a payment decision');
        } catch (BookingRuleException $e) {
            $this->assertSame('override_not_allowed', $e->errorCode);
        }

        // Expiring a hold by hand also marks the payment as failed, like the scheduled expiry does.
        $this->bookings->adminSetStatus($a->fresh(), $admin, AppointmentStatus::Expired, 'abandoned');
        $this->assertSame(PaymentStatus::Failed, $a->fresh()->payment_status);
    }
    public function test_database_unique_index_blocks_duplicates_even_if_application_checks_are_bypassed(): void
    {
        $doctor = $this->doctor();
        $a = $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));

        $this->expectException(QueryException::class);
        Appointment::create([
            'reference' => 'DA-RAWINSRT',
            'patient_id' => $this->patient()->id,
            'doctor_id' => $doctor->id,
            'mode' => 'video',
            'starts_at' => $a->starts_at,
            'ends_at' => $a->ends_at,
            'status' => 'confirmed',
            'duration_minutes' => 30,
            'slot_lock' => $a->slot_lock,
        ]);
    }

    public function test_inactive_doctor_or_unoffered_mode_cannot_be_booked(): void
    {
        $doctor = $this->doctor();
        $doctor->forceFill(['status' => 'inactive'])->save();

        try {
            $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));
            $this->fail('inactive doctor must not be bookable');
        } catch (BookingRuleException $e) {
            $this->assertSame('doctor_unavailable', $e->errorCode);
        }

        $active = $this->doctor();
        $this->expectException(BookingRuleException::class);
        $this->bookings->book($this->patient(), $active, $this->slot(3, '10:00'), ConsultationMode::InPerson);
    }

    public function test_payments_enabled_creates_pending_reservation_that_expires(): void
    {
        app(SettingsService::class)->update(['payments_enabled' => true, 'payment_hold_minutes' => 15]);
        $doctor = $this->doctor();

        $a = $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));
        $this->assertSame(AppointmentStatus::PendingPayment, $a->status);
        $this->assertSame(PaymentStatus::Pending, $a->payment_status);

        // Reservation blocks the slot while valid...
        try {
            $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));
            $this->fail('slot should be held');
        } catch (SlotUnavailableException) {
        }

        // ...and is released once the hold lapses.
        CarbonImmutable::setTestNow(now()->addMinutes(16));
        $this->assertSame(1, $this->bookings->expirePending());
        $this->assertSame(AppointmentStatus::Expired, $a->fresh()->status);
        $this->assertNull($a->fresh()->slot_lock);

        $again = $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));
        $this->assertSame(AppointmentStatus::PendingPayment, $again->status);
    }

    public function test_marking_paid_confirms_the_appointment_and_records_a_payment(): void
    {
        app(SettingsService::class)->update(['payments_enabled' => true]);
        $a = $this->book($this->patient(), $this->doctor(), $this->slot(3, '10:00'));

        $a = $this->bookings->markPaid($a, $this->admin());

        $this->assertSame(AppointmentStatus::Confirmed, $a->status);
        $this->assertSame(PaymentStatus::Paid, $a->payment_status);
        $this->assertSame('manual', $a->payments()->first()->provider);
    }

    // --- cancel ----------------------------------------------------------

    public function test_patient_can_cancel_before_the_deadline_and_the_slot_is_released(): void
    {
        Event::fake([AppointmentCancelled::class]);
        $doctor = $this->doctor();
        $patient = $this->patient();
        $a = $this->book($patient, $doctor, $this->slot(3, '10:00'));

        $a = $this->bookings->cancel($a, $patient, 'Cannot make it');

        $this->assertSame(AppointmentStatus::Cancelled, $a->status);
        $this->assertNull($a->slot_lock);
        $this->assertSame($patient->id, $a->cancelled_by);
        Event::assertDispatched(AppointmentCancelled::class);

        // The released slot can be booked by someone else.
        $this->assertSame(AppointmentStatus::Confirmed, $this->book($this->patient(), $doctor, $this->slot(3, '10:00'))->status);
    }

    public function test_patient_cannot_cancel_inside_the_deadline(): void
    {
        $patient = $this->patient();
        $a = $this->book($patient, $this->doctor(), $this->slot(0, '12:00')); // ~2.5h from now, deadline is 24h

        try {
            $this->bookings->cancel($a, $patient);
            $this->fail('deadline should be enforced');
        } catch (BookingRuleException $e) {
            $this->assertSame('cancellation_deadline_passed', $e->errorCode);
        }

        $this->assertSame(AppointmentStatus::Confirmed, $a->fresh()->status);
    }

    public function test_deadline_follows_the_configured_setting(): void
    {
        app(SettingsService::class)->update(['cancellation_deadline_hours' => 1]);
        $patient = $this->patient();
        $a = $this->book($patient, $this->doctor(), $this->slot(0, '12:00'));

        $this->assertSame(AppointmentStatus::Cancelled, $this->bookings->cancel($a, $patient)->status);
    }

    public function test_cancelling_a_paid_appointment_marks_refund_pending_separately(): void
    {
        $patient = $this->patient();
        $a = $this->book($patient, $this->doctor(), $this->slot(3, '10:00'));
        $a->forceFill(['payment_status' => PaymentStatus::Paid])->save();

        $a = $this->bookings->cancel($a, $patient);

        $this->assertSame(AppointmentStatus::Cancelled, $a->status);
        $this->assertSame(PaymentStatus::RefundPending, $a->payment_status);
    }

    public function test_other_users_cannot_cancel_an_appointment(): void
    {
        $a = $this->book($this->patient(), $this->doctor(), $this->slot(3, '10:00'));

        $this->expectException(BookingRuleException::class);
        $this->bookings->cancel($a, $this->patient());
    }

    public function test_doctor_must_give_a_reason_to_cancel(): void
    {
        $doctor = $this->doctor();
        $a = $this->book($this->patient(), $doctor, $this->slot(0, '12:00'));

        try {
            $this->bookings->cancel($a, $doctor);
            $this->fail('reason required');
        } catch (BookingRuleException $e) {
            $this->assertSame('reason_required', $e->errorCode);
        }

        $this->assertSame(AppointmentStatus::Cancelled, $this->bookings->cancel($a, $doctor, 'Emergency')->status);
    }

    // --- reschedule -------------------------------------------------------

    public function test_reschedule_reserves_new_slot_then_releases_old_one(): void
    {
        Event::fake([AppointmentRescheduled::class]);
        $doctor = $this->doctor();
        $patient = $this->patient();
        $old = $this->book($patient, $doctor, $this->slot(3, '10:00'));

        $new = $this->bookings->reschedule($old, $patient, $this->slot(4, '15:00'));

        $this->assertSame(AppointmentStatus::Rescheduled, $old->fresh()->status);
        $this->assertNull($old->fresh()->slot_lock);
        $this->assertSame(AppointmentStatus::Confirmed, $new->status);
        $this->assertSame($old->id, $new->rescheduled_from_id);
        $this->assertSame(1, $new->reschedule_count);
        $this->assertTrue($new->starts_at->equalTo($this->slot(4, '15:00')));
        Event::assertDispatched(AppointmentRescheduled::class);

        // Old slot is free again, new one is held.
        $this->assertSame(AppointmentStatus::Confirmed, $this->book($this->patient(), $doctor, $this->slot(3, '10:00'))->status);
        $this->expectException(SlotUnavailableException::class);
        $this->book($this->patient(), $doctor, $this->slot(4, '15:00'));
    }

    public function test_failed_reschedule_leaves_the_original_booking_untouched(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $old = $this->book($patient, $doctor, $this->slot(3, '10:00'));
        $this->book($this->patient(), $doctor, $this->slot(4, '15:00')); // target is taken

        try {
            $this->bookings->reschedule($old, $patient, $this->slot(4, '15:00'));
            $this->fail('target slot is taken');
        } catch (SlotUnavailableException) {
        }

        $fresh = $old->fresh();
        $this->assertSame(AppointmentStatus::Confirmed, $fresh->status);
        $this->assertNotNull($fresh->slot_lock);
        $this->assertSame(1, Appointment::where('patient_id', $patient->id)->count());
    }

    public function test_reschedule_can_move_to_an_overlapping_time_of_its_own_slot(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $old = $this->book($patient, $doctor, $this->slot(3, '10:00'));

        // 10:30 does not clash with anyone else; the old booking must not block its own move.
        $new = $this->bookings->reschedule($old, $patient, $this->slot(3, '10:30'));
        $this->assertTrue($new->starts_at->equalTo($this->slot(3, '10:30')));
    }

    public function test_reschedule_respects_deadline_and_limit(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();

        $soon = $this->book($patient, $doctor, $this->slot(0, '12:00'));
        try {
            $this->bookings->reschedule($soon, $patient, $this->slot(5, '10:00'));
            $this->fail('deadline');
        } catch (BookingRuleException $e) {
            $this->assertSame('reschedule_deadline_passed', $e->errorCode);
        }

        $a = $this->book($patient, $doctor, $this->slot(6, '10:00'));
        foreach ([7, 8] as $day) {
            $a = $this->bookings->reschedule($a, $patient, $this->slot($day, '10:00'));
        }
        try {
            $this->bookings->reschedule($a, $patient, $this->slot(9, '10:00'));
            $this->fail('limit');
        } catch (BookingRuleException $e) {
            $this->assertSame('reschedule_limit', $e->errorCode);
        }
    }

    public function test_doctors_cannot_reschedule(): void
    {
        $doctor = $this->doctor();
        $a = $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));

        $this->expectException(BookingRuleException::class);
        $this->bookings->reschedule($a, $doctor, $this->slot(4, '10:00'));
    }

    // --- outcome & transitions -------------------------------------------

    public function test_doctor_records_completed_follow_up_and_no_show_outcomes(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();

        $a = $this->book($patient, $doctor, $this->slot(3, '10:00'));
        $b = $this->book($patient, $doctor, $this->slot(3, '11:00'));

        CarbonImmutable::setTestNow($this->slot(3, '10:05'));
        $a = $this->bookings->recordOutcome($a, $doctor, SessionOutcome::FollowUpRequired, 'Review in two weeks');
        $this->assertSame(AppointmentStatus::Completed, $a->status);
        $this->assertSame(SessionOutcome::FollowUpRequired, $a->outcome);

        CarbonImmutable::setTestNow($this->slot(3, '11:20'));
        $b = $this->bookings->recordOutcome($b, $doctor, SessionOutcome::NoShow, null, 'Patient did not join');
        $this->assertSame(AppointmentStatus::NoShow, $b->status);
        $this->assertNull($b->slot_lock);
    }

    public function test_outcome_requires_the_assigned_doctor_and_a_started_session(): void
    {
        $doctor = $this->doctor();
        $a = $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));

        try {
            $this->bookings->recordOutcome($a, $doctor, SessionOutcome::Completed);
            $this->fail('too early');
        } catch (BookingRuleException $e) {
            $this->assertSame('too_early', $e->errorCode);
        }

        CarbonImmutable::setTestNow($this->slot(3, '10:05'));
        $this->expectException(BookingRuleException::class);
        $this->bookings->recordOutcome($a, $this->doctor(), SessionOutcome::Completed);
    }

    public function test_no_show_requires_a_reason(): void
    {
        $doctor = $this->doctor();
        $a = $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));
        CarbonImmutable::setTestNow($this->slot(3, '10:20'));

        $this->expectException(BookingRuleException::class);
        $this->bookings->recordOutcome($a, $doctor, SessionOutcome::NoShow);
    }

    public function test_terminal_appointments_cannot_change_state(): void
    {
        $patient = $this->patient();
        $a = $this->book($patient, $this->doctor(), $this->slot(3, '10:00'));
        $this->bookings->cancel($a, $patient);

        $this->expectException(BookingRuleException::class);
        $this->bookings->adminSetStatus($a->fresh(), $this->admin(), AppointmentStatus::Confirmed, 'oops');
    }

    public function test_status_transition_table(): void
    {
        $this->assertTrue(AppointmentStatus::Confirmed->canTransitionTo(AppointmentStatus::InProgress));
        $this->assertTrue(AppointmentStatus::InProgress->canTransitionTo(AppointmentStatus::Completed));
        $this->assertFalse(AppointmentStatus::Completed->canTransitionTo(AppointmentStatus::Confirmed));
        $this->assertFalse(AppointmentStatus::Cancelled->canTransitionTo(AppointmentStatus::Confirmed));
        $this->assertFalse(AppointmentStatus::InProgress->canTransitionTo(AppointmentStatus::Cancelled));
        $this->assertFalse(AppointmentStatus::PendingPayment->canTransitionTo(AppointmentStatus::Completed));
        $this->assertTrue(AppointmentStatus::PendingPayment->canTransitionTo(AppointmentStatus::Expired));
    }

    public function test_every_status_change_is_written_to_the_event_timeline(): void
    {
        $patient = $this->patient();
        $a = $this->book($patient, $this->doctor(), $this->slot(3, '10:00'));
        $this->bookings->cancel($a, $patient, 'Change of plans');

        $events = $a->fresh()->events;
        $this->assertSame(['created', 'cancelled'], $events->pluck('event_type')->all());
        $this->assertSame('confirmed', $events->last()->old_value);
        $this->assertSame('cancelled', $events->last()->new_value);
        $this->assertSame($patient->id, $events->last()->actor_id);
    }
}
