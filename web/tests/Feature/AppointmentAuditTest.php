<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Models\Appointment;
use App\Models\CustomerProfile;
use App\Models\DoctorAvailability;
use App\Notifications\AppointmentNotification;
use App\Services\BookingService;
use App\Services\DoctorAvailabilityService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cross-cutting checks from the appointment audit: e-mail facts, IST everywhere, schedule changes, in-progress rules. */
class AppointmentAuditTest extends TestCase
{
    use RefreshDatabase;

    private function book($patient, $doctor, $start, ConsultationMode $mode = ConsultationMode::Video): Appointment
    {
        return app(BookingService::class)->book($patient, $doctor, $start, $mode);
    }

    private function mailText(AppointmentNotification $n, $notifiable): string
    {
        $mail = $n->toMail($notifiable);

        return $mail->subject."\n".implode("\n", array_merge([$mail->greeting], $mail->introLines, [$mail->actionText, $mail->actionUrl]));
    }

    public function test_the_confirmation_email_carries_every_fact_from_the_appointment_record(): void
    {
        $patient = $this->patient(['name' => 'Priya Sharma']);
        $doctor = $this->doctor();
        $a = $this->book($patient, $doctor, $this->slot(12, '10:00')); // Sat 14 Nov 2026, 10:00 AM

        $text = $this->mailText(new AppointmentNotification('booked', $a), $patient);

        $this->assertStringContainsString('Priya Sharma', $text, 'patient name');
        $this->assertStringContainsString($doctor->doctorProfile->displayName(), $text, 'doctor name');
        $this->assertStringContainsString('Sat, 14 Nov 2026', $text, 'date');
        $this->assertStringContainsString('10:00 AM – 10:30 AM IST', $text, 'start and end, IST');
        $this->assertStringContainsString('Video consultation', $text, 'consultation type');
        $this->assertStringContainsString($a->reference, $text, 'reference');
        $this->assertStringContainsString('Join consultation', $text, 'how to join');
        $this->assertStringContainsString('9:50 AM IST', $text, 'room opens 10 minutes before');
        $this->assertStringContainsString('11:00 AM IST', $text, 'room closes 30 minutes after the booked end');
        $this->assertSame(route('download'), $n = (new AppointmentNotification('booked', $a))->toMail($patient)->actionUrl, 'app link');
        $this->assertMatchesRegularExpression('/^DA-[A-Z0-9]{8}$/', $a->reference);
    }

    public function test_an_edited_template_cannot_remove_the_facts_from_the_email(): void
    {
        $patient = $this->patient();
        $a = $this->book($patient, $this->doctor(), $this->slot(3, '10:00'));
        \App\Models\NotificationTemplate::create(['key' => 'booked', 'name' => 'x', 'subject' => 'Hi', 'body' => 'Booked.', 'is_active' => true]);

        $text = $this->mailText(new AppointmentNotification('booked', $a), $patient);

        $this->assertStringContainsString($a->reference, $text);
        $this->assertStringContainsString('10:00 AM – 10:30 AM IST', $text);
    }

    public function test_notification_times_are_ist_for_everyone_whatever_the_device_timezone(): void
    {
        $patient = $this->patient();
        CustomerProfile::updateOrCreate(['user_id' => $patient->id], ['timezone' => 'America/New_York']);
        $doctor = $this->doctor();
        $a = $this->book($patient, $doctor, $this->slot(3, '10:00'));

        $forPatient = (new AppointmentNotification('booked', $a))->pushBody($patient->fresh());
        $forDoctor = (new AppointmentNotification('booked', $a))->pushBody($doctor);

        $this->assertStringContainsString('10:00 AM – 10:30 AM IST', $forPatient);
        $this->assertStringContainsString('10:00 AM – 10:30 AM IST', $forDoctor);
        $this->assertStringNotContainsString('EST', $forPatient);
    }

    public function test_changing_the_schedule_never_cancels_bookings_but_tells_the_doctor_and_the_patient(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $a = $this->book($patient, $doctor, $this->slot(3, '10:00')); // Thu 5 Nov
        $patient->notifications()->delete();
        $doctor->notifications()->delete();
        $weekday = $a->startsAtLocal()->dayOfWeek;

        // Thursday is switched off; every other day keeps its hours.
        $hours = collect(range(0, 6))->reject(fn ($d) => $d === $weekday)->map(fn ($d) => ['weekday' => $d, 'start_time' => '09:00', 'end_time' => '17:00'])->values()->all();
        $affected = app(DoctorAvailabilityService::class)->replaceWeekly($doctor, $hours, [], acknowledgeConflicts: true);

        $this->assertSame([$a->id], $affected->pluck('id')->all());
        $this->assertSame(AppointmentStatus::Confirmed, $a->fresh()->status, 'the confirmed booking is untouched');

        $forDoctor = $doctor->notifications()->first()->data;
        $this->assertSame('availability_changed', $forDoctor['kind']);
        $this->assertStringContainsString('1 upcoming appointment is outside your new hours', $forDoctor['body']);
        $forPatient = $patient->notifications()->first()->data;
        $this->assertSame('availability_changed', $forPatient['kind']);
        $this->assertStringContainsString('still booked', $forPatient['body']);
        $this->assertSame("/patient/appointment/{$a->id}", $forPatient['route']);

        // Slots on that day are gone for new bookings (day disabled) ...
        $this->assertTrue(app(\App\Services\Availability\AvailabilityService::class)->slotsForDate($doctor, $a->startsAtLocal()->toDateString())->isEmpty());
    }

    public function test_a_schedule_change_that_still_covers_the_booking_notifies_nobody(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $a = $this->book($patient, $doctor, $this->slot(3, '10:00'));
        $patient->notifications()->delete();
        $doctor->notifications()->delete();

        $hours = collect(range(0, 6))->map(fn ($d) => ['weekday' => $d, 'start_time' => '08:00', 'end_time' => '18:00'])->all();
        $breaks = collect(range(0, 6))->map(fn ($d) => ['weekday' => $d, 'start_time' => '13:00', 'end_time' => '14:00'])->all();
        $affected = app(DoctorAvailabilityService::class)->replaceWeekly($doctor, $hours, $breaks);

        $this->assertTrue($affected->isEmpty());
        $this->assertSame(0, $patient->notifications()->count());
        $this->assertSame(0, $doctor->notifications()->count());
    }

    public function test_a_new_break_over_a_booked_slot_counts_as_affected(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $a = $this->book($patient, $doctor, $this->slot(3, '10:00'));
        $hours = collect(range(0, 6))->map(fn ($d) => ['weekday' => $d, 'start_time' => '09:00', 'end_time' => '17:00'])->all();
        $breaks = collect(range(0, 6))->map(fn ($d) => ['weekday' => $d, 'start_time' => '10:15', 'end_time' => '10:45'])->all();

        $affected = app(DoctorAvailabilityService::class)->replaceWeekly($doctor, $hours, $breaks, acknowledgeConflicts: true);

        $this->assertSame([$a->id], $affected->pluck('id')->all());
    }

    public function test_the_api_reports_how_many_bookings_a_schedule_change_affected(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $this->book($patient, $doctor, $this->slot(3, '10:00'));
        $weekday = $this->slot(3, '10:00')->setTimezone('Asia/Kolkata')->dayOfWeek;
        $hours = collect(range(0, 6))->reject(fn ($d) => $d === $weekday)->map(fn ($d) => ['weekday' => $d, 'start_time' => '09:00', 'end_time' => '17:00'])->values()->all();

        $this->actingAs($doctor, 'sanctum')->putJson('/api/v1/doctor/availability', ['hours' => $hours, 'breaks' => [], 'acknowledge_conflicts' => true])
            ->assertOk()
            ->assertJsonPath('meta.affected_appointments', 1)
            ->assertJsonCount(6, 'data.hours');
    }

    public function test_overlapping_windows_and_breaks_are_rejected(): void
    {
        $doctor = $this->doctor();
        $svc = app(DoctorAvailabilityService::class);

        $this->expectExceptionMessage('overlapping times');
        $svc->replaceWeekly($doctor, [
            ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '12:00'],
            ['weekday' => 1, 'start_time' => '11:00', 'end_time' => '15:00'],
        ]);
    }

    public function test_multiple_windows_and_breaks_on_one_day_produce_only_valid_30_minute_slots(): void
    {
        $doctor = $this->doctor([], withHours: false);
        $svc = app(DoctorAvailabilityService::class);
        // Monday: 09:00-12:00 and 15:00-18:00, with breaks 10:00-10:30 and 16:00-16:30.
        $svc->replaceWeekly($doctor, [
            ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '12:00'],
            ['weekday' => 1, 'start_time' => '15:00', 'end_time' => '18:00'],
        ], [
            ['weekday' => 1, 'start_time' => '10:00', 'end_time' => '10:30'],
            ['weekday' => 1, 'start_time' => '16:00', 'end_time' => '16:30'],
        ]);

        $slots = app(\App\Services\Availability\AvailabilityService::class)->slotsForDate($doctor, '2026-11-09') // a Monday
            ->filter->isAvailable()->map(fn ($s) => $s->startsAt->setTimezone('Asia/Kolkata')->format('H:i'))->values()->all();

        $this->assertSame(['09:00', '09:30', '10:30', '11:00', '11:30', '15:00', '15:30', '16:30', '17:00', '17:30'], $slots);
        $this->assertSame(
            ['weekday' => 1],
            ['weekday' => DoctorAvailability::where('doctor_id', $doctor->id)->where('type', 'work')->value('weekday')],
        );
    }

    public function test_a_booked_slot_disappears_and_cannot_be_booked_twice(): void
    {
        $doctor = $this->doctor();
        $first = $this->patient();
        $second = $this->patient();
        $start = $this->slot(3, '10:00');
        $this->book($first, $doctor, $start);

        $times = app(\App\Services\Availability\AvailabilityService::class)->slotsForDate($doctor, $start)
            ->filter->isAvailable()->map(fn ($s) => $s->startsAt->setTimezone('Asia/Kolkata')->format('H:i'))->all();
        $this->assertNotContains('10:00', $times);

        $this->expectException(\App\Exceptions\SlotUnavailableException::class);
        $this->book($second, $doctor, $start);
    }

    public function test_cancel_and_reschedule_are_refused_once_the_consultation_is_in_progress(): void
    {
        $patient = $this->patient();
        $a = $this->book($patient, $this->doctor(), $this->slot(3, '10:00'));
        $a->forceFill(['status' => AppointmentStatus::InProgress])->save();
        $bookings = app(BookingService::class);

        $this->assertSame('not_cancellable', $bookings->cancelBlocker($a->fresh(), $patient)[0]);
        $this->assertSame('not_reschedulable', $bookings->rescheduleBlocker($a->fresh(), $patient)[0]);

        $this->actingAs($patient, 'sanctum')->getJson("/api/v1/appointments/{$a->id}")
            ->assertOk()
            ->assertJsonPath('data.actions.can_cancel', false)
            ->assertJsonPath('data.actions.can_reschedule', false);
    }

    public function test_cancelling_releases_the_slot_for_the_next_patient(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $start = $this->slot(3, '10:00');
        $a = $this->book($patient, $doctor, $start);
        app(BookingService::class)->cancel($a, $patient);

        $again = $this->book($this->patient(), $doctor, $start);

        $this->assertSame(AppointmentStatus::Confirmed, $again->status);
    }

    public function test_the_platform_timezone_is_ist_and_the_api_sends_utc_plus_the_ist_wall_clock(): void
    {
        $this->assertSame('Asia/Kolkata', app(SettingsService::class)->timezone());

        // The reference appointment: 14 Nov 2026, 10:00 PM - 10:30 PM IST.
        $patient = $this->patient();
        $doctor = $this->doctor([], withHours: false);
        DoctorAvailability::create(['doctor_id' => $doctor->id, 'weekday' => 6, 'start_time' => '08:00', 'end_time' => '23:00', 'type' => 'work']);
        $a = $this->book($patient, $doctor, $this->slot(12, '22:00'));

        $this->actingAs($patient, 'sanctum')->getJson("/api/v1/appointments/{$a->id}")
            ->assertOk()
            ->assertJsonPath('data.starts_at', '2026-11-14T16:30:00+00:00')
            ->assertJsonPath('data.ends_at', '2026-11-14T17:00:00+00:00')
            ->assertJsonPath('data.timezone', 'Asia/Kolkata')
            ->assertJsonPath('data.starts_at_local', '2026-11-14 22:00')
            ->assertJsonPath('data.ends_at_local', '2026-11-14 22:30')
            ->assertJsonPath('data.duration_minutes', 30)
            ->assertJsonPath('data.join.opens_at', '2026-11-14T16:20:00+00:00')   // 9:50 PM IST
            ->assertJsonPath('data.join.closes_at', '2026-11-14T17:30:00+00:00'); // 11:00 PM IST
    }

    public function test_finished_calls_complete_and_unjoined_rooms_become_no_shows_an_hour_after_the_booked_end(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $joined = $this->book($patient, $doctor, $this->slot(3, '10:00'));
        $missed = $this->book($this->patient(), $doctor, $this->slot(3, '11:00'));
        $joined->forceFill(['status' => AppointmentStatus::InProgress])->save();
        $joined->videoSession->forceFill(['status' => \App\Enums\VideoSessionStatus::Ended, 'doctor_joined_at' => now(), 'patient_joined_at' => now()])->save();
        $patient->notifications()->delete();
        $bookings = app(BookingService::class);

        // 10:30 booked end + 59 minutes: the doctor still has time to record the real outcome.
        \Carbon\CarbonImmutable::setTestNow($this->slot(3, '11:29'));
        $this->assertSame(['completed' => 0, 'no_show' => 0], $bookings->closeFinished());

        // 11:31 is more than an hour after the 10:30 end of the first appointment; the second (ends 11:30) is not yet due.
        \Carbon\CarbonImmutable::setTestNow($this->slot(3, '11:31'));
        $this->assertSame(['completed' => 1, 'no_show' => 0], $bookings->closeFinished());
        $this->assertSame(AppointmentStatus::Completed, $joined->fresh()->status);
        $this->assertSame('status_changed', $patient->notifications()->first()->data['kind']);
        $this->assertDatabaseHas('appointment_events', ['appointment_id' => $joined->id, 'event_type' => 'auto_closed', 'new_value' => 'completed']);

        \Carbon\CarbonImmutable::setTestNow($this->slot(3, '12:31'));
        $this->assertSame(['completed' => 0, 'no_show' => 1], $bookings->closeFinished());
        $this->assertSame(AppointmentStatus::NoShow, $missed->fresh()->status);
        $this->assertSame(['completed' => 0, 'no_show' => 0], $bookings->closeFinished(), 'idempotent');
    }

    public function test_the_doctor_recording_the_outcome_tells_the_patient(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $a = $this->book($patient, $doctor, $this->slot(3, '10:00'));
        $a->forceFill(['status' => AppointmentStatus::InProgress])->save();
        $patient->notifications()->delete();
        \Carbon\CarbonImmutable::setTestNow($this->slot(3, '10:20'));

        app(BookingService::class)->recordOutcome($a->fresh(), $doctor, \App\Enums\SessionOutcome::Completed, 'Done');

        $n = $patient->notifications()->first()->data;
        $this->assertSame('status_changed', $n['kind']);
        $this->assertStringContainsString('Completed', $n['body']);
    }
}
