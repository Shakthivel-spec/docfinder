<?php

namespace Tests\Feature\Api;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Models\Appointment;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AppointmentApiTest extends TestCase
{
    use RefreshDatabase;

    private function book($patient, $doctor, $start): Appointment
    {
        return app(BookingService::class)->book($patient, $doctor, $start, ConsultationMode::Video);
    }

    private function payload($doctor, string $when, array $extra = []): array
    {
        return array_merge([
            'doctor_id' => $doctor->id,
            'starts_at' => $this->slot(3, $when)->toIso8601String(),
            'mode' => 'video',
        ], $extra);
    }

    // --- booking ----------------------------------------------------------

    public function test_patient_books_an_appointment(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        Sanctum::actingAs($patient);

        $this->postJson('/api/v1/appointments', $this->payload($doctor, '10:00', ['note' => 'Recurring headaches']))
            ->assertCreated()
            ->assertJsonPath('data.status.value', 'confirmed')
            ->assertJsonPath('data.payment_status.value', 'not_required')
            ->assertJsonPath('data.fee_amount', 500)
            ->assertJsonPath('data.doctor.id', $doctor->id)
            ->assertJsonPath('data.timezone', 'Asia/Kolkata')
            ->assertJsonPath('data.starts_at_local', '2026-11-05 10:00')
            ->assertJsonPath('data.actions.can_cancel', true)
            ->assertJsonStructure(['data' => ['reference', 'join' => ['can_join', 'reason', 'opens_at']]]);

        $this->assertSame(1, Appointment::count());
    }

    public function test_conflicting_booking_returns_409_with_a_machine_readable_code(): void
    {
        $doctor = $this->doctor();
        $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));
        Sanctum::actingAs($this->patient());

        $this->postJson('/api/v1/appointments', $this->payload($doctor, '10:00'))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'slot_unavailable');
    }

    public function test_idempotency_key_header_makes_retries_safe(): void
    {
        $doctor = $this->doctor();
        Sanctum::actingAs($this->patient());

        $first = $this->withHeader('Idempotency-Key', 'abc-123')->postJson('/api/v1/appointments', $this->payload($doctor, '10:00'))->assertCreated();
        $retry = $this->withHeader('Idempotency-Key', 'abc-123')->postJson('/api/v1/appointments', $this->payload($doctor, '10:00'))->assertCreated();

        $this->assertSame($first->json('data.id'), $retry->json('data.id'));
        $this->assertSame(1, Appointment::count());
    }

    public function test_booking_validates_the_payload(): void
    {
        $doctor = $this->doctor();
        Sanctum::actingAs($this->patient());

        $this->postJson('/api/v1/appointments', [])->assertJsonValidationErrors(['doctor_id', 'starts_at', 'mode']);
        $this->postJson('/api/v1/appointments', $this->payload($doctor, '10:00', ['mode' => 'carrier-pigeon']))->assertJsonValidationErrors('mode');
        $this->postJson('/api/v1/appointments', $this->payload($doctor, '10:00', ['doctor_id' => $this->patient()->id]))->assertJsonValidationErrors('doctor_id');
        $this->postJson('/api/v1/appointments', $this->payload($doctor, '10:00', ['starts_at' => 'whenever']))->assertJsonValidationErrors('starts_at');
    }

    public function test_doctors_and_admins_cannot_book_appointments(): void
    {
        $doctor = $this->doctor();

        Sanctum::actingAs($this->doctor());
        $this->postJson('/api/v1/appointments', $this->payload($doctor, '10:00'))->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->postJson('/api/v1/appointments', $this->payload($doctor, '10:00'))->assertForbidden();
    }

    // --- lists & IDOR -----------------------------------------------------

    public function test_patient_lists_only_their_own_appointments_by_scope(): void
    {
        $doctor = $this->doctor();
        $me = $this->patient();
        $mine = $this->book($me, $doctor, $this->slot(3, '10:00'));
        $this->book($this->patient(), $doctor, $this->slot(3, '11:00')); // someone else's
        $cancelled = $this->book($me, $doctor, $this->slot(4, '10:00'));
        app(BookingService::class)->cancel($cancelled, $me);

        Sanctum::actingAs($me);

        $upcoming = collect($this->getJson('/api/v1/appointments')->assertOk()->json('data'))->pluck('id');
        $this->assertSame([$mine->id], $upcoming->all());

        $past = collect($this->getJson('/api/v1/appointments?scope=past')->json('data'))->pluck('id');
        $this->assertSame([$cancelled->id], $past->all());

        $this->assertSame([$cancelled->id], collect($this->getJson('/api/v1/appointments/history')->json('data'))->pluck('id')->all());
        $this->assertCount(2, $this->getJson('/api/v1/appointments?scope=all')->json('data'));
    }

    public function test_patient_cannot_read_or_change_another_patients_appointment(): void
    {
        $doctor = $this->doctor();
        $owner = $this->patient();
        $appointment = $this->book($owner, $doctor, $this->slot(3, '10:00'));

        Sanctum::actingAs($this->patient()); // a different patient

        // 404 (not 403) so ids cannot be probed.
        $this->getJson("/api/v1/appointments/{$appointment->id}")->assertNotFound();
        $this->postJson("/api/v1/appointments/{$appointment->id}/cancel")->assertNotFound();
        $this->postJson("/api/v1/appointments/{$appointment->id}/reschedule", ['starts_at' => $this->slot(4, '10:00')->toIso8601String()])->assertNotFound();
        $this->getJson("/api/v1/appointments/{$appointment->id}/reschedule-slots?date=2026-11-06")->assertNotFound();
        $this->postJson("/api/v1/appointments/{$appointment->id}/join-token")->assertNotFound();

        $this->assertSame(AppointmentStatus::Confirmed, $appointment->fresh()->status);
    }

    public function test_appointment_detail_includes_timeline_and_hides_clinical_notes_from_the_patient(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $a = $this->book($patient, $doctor, $this->slot(3, '10:00'));
        $a->forceFill(['session_note' => 'Private clinical note'])->save();
        Sanctum::actingAs($patient);

        $res = $this->getJson("/api/v1/appointments/{$a->id}")->assertOk()
            ->assertJsonPath('data.timeline.0.event', 'created');

        $this->assertArrayNotHasKey('session_note', $res->json('data'));
        $this->assertStringNotContainsString('Private clinical note', $res->getContent());
    }

    // --- cancel / reschedule ---------------------------------------------

    public function test_cancel_and_deadline_errors(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $far = $this->book($patient, $doctor, $this->slot(3, '10:00'));
        $near = $this->book($patient, $doctor, $this->slot(0, '12:00'));
        Sanctum::actingAs($patient);

        $this->postJson("/api/v1/appointments/{$far->id}/cancel", ['reason' => 'Travelling'])
            ->assertOk()->assertJsonPath('data.status.value', 'cancelled')->assertJsonPath('data.cancellation_reason', 'Travelling');

        $this->postJson("/api/v1/appointments/{$near->id}/cancel")
            ->assertStatus(422)->assertJsonPath('error.code', 'cancellation_deadline_passed');

        $this->postJson("/api/v1/appointments/{$far->id}/cancel")->assertStatus(422)->assertJsonPath('error.code', 'not_cancellable');
    }

    public function test_actions_flags_tell_the_client_what_is_allowed(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $near = $this->book($patient, $doctor, $this->slot(0, '12:00'));
        Sanctum::actingAs($patient);

        $this->getJson("/api/v1/appointments/{$near->id}")->assertOk()
            ->assertJsonPath('data.actions.can_cancel', false)
            ->assertJsonPath('data.actions.can_reschedule', false)
            ->assertJsonPath('data.actions.cancel_blocked_reason', fn ($r) => str_contains($r, '24 hours'));
    }

    public function test_reschedule_moves_the_booking_and_frees_the_old_slot(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $old = $this->book($patient, $doctor, $this->slot(3, '10:00'));
        Sanctum::actingAs($patient);

        $dates = $this->getJson("/api/v1/appointments/{$old->id}/reschedule-dates")->assertOk()->json('data');
        $this->assertNotEmpty($dates);

        $slots = collect($this->getJson("/api/v1/appointments/{$old->id}/reschedule-slots?date=2026-11-05")->assertOk()->json('data'));
        $this->assertTrue($slots->firstWhere('start_local', '10:00')['available'], 'own slot counts as free while rescheduling');

        $res = $this->postJson("/api/v1/appointments/{$old->id}/reschedule", ['starts_at' => $this->slot(4, '15:00')->toIso8601String()])
            ->assertOk()->assertJsonPath('data.status.value', 'confirmed')->assertJsonPath('data.reschedule_count', 1)
            ->assertJsonPath('data.rescheduled_from_id', $old->id);

        $this->assertSame(AppointmentStatus::Rescheduled, $old->fresh()->status);
        $this->assertSame($patient->id, Appointment::find($res->json('data.id'))->patient_id);
    }

    public function test_doctors_cannot_reschedule_through_the_patient_endpoint(): void
    {
        $doctor = $this->doctor();
        $a = $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));
        Sanctum::actingAs($doctor);

        $this->postJson("/api/v1/appointments/{$a->id}/reschedule", ['starts_at' => $this->slot(4, '10:00')->toIso8601String()])->assertForbidden();
    }

    // --- doctor side -------------------------------------------------------

    public function test_doctor_sees_only_their_own_appointments_and_never_patient_contact_details(): void
    {
        $doctor = $this->doctor();
        $other = $this->doctor();
        $patient = $this->patient(['name' => 'Priya Sharma', 'email' => 'priya.private@example.com', 'phone' => '+919876543210']);
        $mine = $this->book($patient, $doctor, $this->slot(3, '10:00'));
        $theirs = $this->book($this->patient(), $other, $this->slot(3, '10:00'));

        Sanctum::actingAs($doctor);

        $res = $this->getJson('/api/v1/doctor/appointments')->assertOk();
        $this->assertSame([$mine->id], collect($res->json('data'))->pluck('id')->all());
        $this->assertSame('Priya Sharma', $res->json('data.0.patient.name'));
        $this->assertStringNotContainsString('priya.private@example.com', $res->getContent());
        $this->assertStringNotContainsString('+919876543210', $res->getContent());

        $this->getJson("/api/v1/doctor/appointments/{$mine->id}")->assertOk()->assertJsonPath('data.timeline.0.event', 'created');
        $this->getJson("/api/v1/doctor/appointments/{$theirs->id}")->assertNotFound();
        $this->patchJson("/api/v1/doctor/appointments/{$theirs->id}/status", ['outcome' => 'completed'])->assertNotFound();
    }

    public function test_patients_cannot_use_doctor_endpoints(): void
    {
        Sanctum::actingAs($this->patient());

        $this->getJson('/api/v1/doctor/appointments')->assertForbidden()->assertJsonPath('error.code', 'forbidden');
        $this->getJson('/api/v1/doctor/dashboard')->assertForbidden();
        $this->getJson('/api/v1/doctor/availability')->assertForbidden();
        $this->putJson('/api/v1/doctor/availability', ['hours' => []])->assertForbidden();
    }

    public function test_doctor_records_outcome_and_patient_sees_it_in_history(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $a = $this->book($patient, $doctor, $this->slot(3, '10:00'));

        Sanctum::actingAs($doctor);
        $this->patchJson("/api/v1/doctor/appointments/{$a->id}/status", ['outcome' => 'completed'])
            ->assertStatus(422)->assertJsonPath('error.code', 'too_early');

        CarbonImmutable::setTestNow($this->slot(3, '10:10'));
        $this->patchJson("/api/v1/doctor/appointments/{$a->id}/status", ['outcome' => 'follow_up_required', 'note' => 'Review in 2 weeks'])
            ->assertOk()->assertJsonPath('data.status.value', 'completed')->assertJsonPath('data.outcome.value', 'follow_up_required')
            ->assertJsonPath('data.session_note', 'Review in 2 weeks');

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($patient);
        $res = $this->getJson('/api/v1/appointments/history')->assertOk();
        $this->assertSame('follow_up_required', $res->json('data.0.outcome.value'));
        $this->assertArrayNotHasKey('session_note', $res->json('data.0'), 'patients never receive the doctor\'s session note');
    }

    public function test_no_show_requires_a_reason(): void
    {
        $doctor = $this->doctor();
        $a = $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));
        CarbonImmutable::setTestNow($this->slot(3, '10:20'));
        Sanctum::actingAs($doctor);

        $this->patchJson("/api/v1/doctor/appointments/{$a->id}/status", ['outcome' => 'no_show'])->assertJsonValidationErrors('no_show_reason');
        $this->patchJson("/api/v1/doctor/appointments/{$a->id}/status", ['outcome' => 'no_show', 'no_show_reason' => 'Did not join'])
            ->assertOk()->assertJsonPath('data.status.value', 'no_show');
    }

    public function test_doctor_dashboard_and_scoped_listing(): void
    {
        $doctor = $this->doctor();
        $this->book($this->patient(), $doctor, $this->slot(0, '15:00')); // later today
        $this->book($this->patient(), $doctor, $this->slot(3, '10:00'));
        Sanctum::actingAs($doctor);

        $this->getJson('/api/v1/doctor/dashboard')->assertOk()
            ->assertJsonPath('data.today_count', 1)->assertJsonPath('data.upcoming_count', 2);

        $this->assertCount(1, $this->getJson('/api/v1/doctor/appointments?scope=today')->json('data'));
        $this->assertCount(1, $this->getJson('/api/v1/doctor/appointments?date=2026-11-05')->json('data'));
        $this->getJson('/api/v1/doctor/appointments?status=bogus')->assertJsonValidationErrors('status');
    }

    public function test_doctor_can_cancel_with_a_reason_and_the_patient_sees_it(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $a = $this->book($patient, $doctor, $this->slot(3, '10:00'));
        Sanctum::actingAs($doctor);

        $this->postJson("/api/v1/doctor/appointments/{$a->id}/cancel")->assertStatus(422)->assertJsonPath('error.code', 'reason_required');
        $this->postJson("/api/v1/doctor/appointments/{$a->id}/cancel", ['reason' => 'Family emergency'])
            ->assertOk()->assertJsonPath('data.status.value', 'cancelled');

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($patient);
        $this->getJson("/api/v1/appointments/{$a->id}")->assertJsonPath('data.cancellation_reason', 'Family emergency');
    }

    // --- notifications ----------------------------------------------------

    public function test_booking_notifies_both_parties_and_notifications_can_be_read(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $this->book($patient, $doctor, $this->slot(3, '10:00'));

        $this->assertSame(1, $patient->notifications()->count());
        $this->assertSame(1, $doctor->notifications()->count());

        Sanctum::actingAs($patient);
        $list = $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.unread', 1);
        $id = $list->json('data.0.id');
        $this->assertSame('Appointment confirmed', $list->json('data.0.title'));

        $this->patchJson("/api/v1/notifications/{$id}/read")->assertOk();
        $this->getJson('/api/v1/notifications')->assertJsonPath('meta.unread', 0);

        // Cannot touch someone else's notification.
        $theirs = $doctor->notifications()->first();
        $this->patchJson("/api/v1/notifications/{$theirs->id}/read")->assertNotFound();

        $this->postJson('/api/v1/notifications/read-all')->assertOk();
    }
}
