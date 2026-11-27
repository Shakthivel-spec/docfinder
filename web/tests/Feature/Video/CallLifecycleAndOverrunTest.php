<?php

namespace Tests\Feature\Video;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Enums\VideoSessionStatus;
use App\Models\Appointment;
use App\Models\User;
use App\Services\BookingService;
use App\Services\ConsultationOverrunService;
use App\Services\Video\VideoService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Both-side call termination, duration handling and the consultation-overrun workflow. */
class CallLifecycleAndOverrunTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private User $patient;

    private User $patient2;

    private Appointment $a1;   // 10:00-10:30

    private Appointment $a2;   // 10:30-11:00, same doctor

    protected function setUp(): void
    {
        parent::setUp();
        config(['doctorapp.video.agora.app_id' => 'app-id-123', 'doctorapp.video.agora.app_certificate' => 'cert-456']);

        $this->doctor = $this->doctor();
        $this->patient = $this->patient();
        $this->patient2 = $this->patient();
        $bookings = app(BookingService::class);
        $this->a1 = $bookings->book($this->patient, $this->doctor, $this->slot(3, '10:00'), ConsultationMode::Video);
        $this->a2 = $bookings->book($this->patient2, $this->doctor, $this->slot(3, '10:30'), ConsultationMode::Video);
    }

    private function at(string $hm): void
    {
        CarbonImmutable::setTestNow($this->slot(3, $hm));
    }

    private function video(): VideoService
    {
        return app(VideoService::class);
    }

    private function connect(User $user, ?Appointment $a = null): void
    {
        $a ??= $this->a1;
        $this->video()->issueJoinToken($a->fresh('videoSession'), $user);
        $this->video()->start($a->fresh('videoSession'), $user);
    }

    private function joinStatus(User $as, ?Appointment $a = null): array
    {
        Sanctum::actingAs($as);

        return $this->getJson('/api/v1/appointments/'.($a ?? $this->a1)->id.'/join-status')->assertOk()->json('data');
    }

    // --- both-side termination ---------------------------------------------------

    public function test_when_the_patient_hangs_up_the_doctors_app_learns_the_call_ended(): void
    {
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->connect($this->patient);
        $this->assertNull($this->joinStatus($this->doctor)['ended_by']);

        Sanctum::actingAs($this->patient);
        $this->postJson("/api/v1/appointments/{$this->a1->id}/session-end", ['hangup' => true])->assertOk()
            ->assertJsonPath('data.status', 'ended')->assertJsonPath('data.ended_by', 'patient');

        $seen = $this->joinStatus($this->doctor);
        $this->assertSame('ended', $seen['session_status']);
        $this->assertSame('patient', $seen['ended_by']);
        $this->assertNotNull($seen['ended_at']);
        $this->assertSame(VideoSessionStatus::Ended, $this->a1->fresh()->videoSession->status);
    }

    public function test_when_the_doctor_ends_it_the_patients_app_learns_it_too(): void
    {
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->connect($this->patient);

        Sanctum::actingAs($this->doctor);
        $this->postJson("/api/v1/appointments/{$this->a1->id}/session-end", ['hangup' => true])->assertOk();

        $seen = $this->joinStatus($this->patient);
        $this->assertSame('ended', $seen['session_status']);
        $this->assertSame('doctor', $seen['ended_by']);
    }

    public function test_a_plain_leave_by_the_patient_does_not_end_the_doctors_call(): void
    {
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->connect($this->patient);

        Sanctum::actingAs($this->patient);
        $this->postJson("/api/v1/appointments/{$this->a1->id}/session-end")->assertOk()->assertJsonPath('data.status', 'active');

        $this->assertSame('active', $this->joinStatus($this->doctor)['session_status'], 'a dropped connection is not a hang-up');
    }

    public function test_ending_twice_records_one_end_and_one_notification(): void
    {
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->connect($this->patient);

        $this->video()->end($this->a1, $this->patient, null, true);
        $this->video()->end($this->a1, $this->patient, null, true);
        $this->video()->end($this->a1, $this->doctor, null, true);

        $session = $this->a1->fresh()->videoSession;
        $this->assertSame(1, $session->events()->where('type', 'ended')->count());
        $this->assertSame('patient', $session->ended_by, 'the first hang-up wins');
        $this->assertSame(1, $this->doctor->notifications()->where('data->kind', 'call_ended')->count());
        $this->assertSame(0, $this->patient->notifications()->where('data->kind', 'call_ended')->count(), 'the person who hung up is not told');
    }

    public function test_the_appointment_stays_in_progress_after_the_call_ends_until_the_doctor_completes_it(): void
    {
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->connect($this->patient);
        $this->video()->end($this->a1, $this->patient, null, true);

        $this->assertSame(AppointmentStatus::InProgress, $this->a1->fresh()->status, 'call status and appointment status are separate');
    }

    public function test_the_other_side_is_told_when_someone_joins(): void
    {
        $this->at('09:55');
        $this->connect($this->doctor);

        $n = $this->patient->notifications()->where('data->kind', 'doctor_joined')->get();
        $this->assertCount(1, $n);
        $this->assertSame("/room/{$this->a1->id}", $n[0]->data['route'], 'tapping goes straight into the room');

        $this->connect($this->patient);
        $this->assertSame(1, $this->doctor->notifications()->where('data->kind', 'patient_joined')->count());

        // A reconnect is not announced again.
        $this->video()->end($this->a1, $this->patient);
        $this->video()->issueJoinToken($this->a1->fresh('videoSession'), $this->patient);
        $this->video()->start($this->a1->fresh('videoSession'), $this->patient);
        $this->assertSame(1, $this->doctor->notifications()->where('data->kind', 'patient_joined')->count());
    }

    // --- duration -----------------------------------------------------------------

    public function test_at_twenty_minutes_of_thirty_the_appointment_is_in_progress_with_ten_minutes_left(): void
    {
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->at('10:20');

        $s = $this->joinStatus($this->doctor);
        $this->assertSame('in_progress', $s['appointment_status']);
        $this->assertFalse($s['overdue']);
        $this->assertSame(600, $s['seconds_remaining']);

        Sanctum::actingAs($this->doctor);
        $this->getJson("/api/v1/doctor/appointments/{$this->a1->id}")->assertJsonPath('data.lifecycle.value', 'in_progress');
    }

    public function test_at_thirty_one_minutes_it_is_overdue_but_nothing_is_cut_and_the_doctor_can_still_reconnect(): void
    {
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->at('10:40'); // 10 minutes over, past the nominal join window

        $s = $this->joinStatus($this->doctor);
        $this->assertTrue($s['overdue']);
        $this->assertSame(0, $s['seconds_remaining']);
        $this->assertSame('in_progress', $s['appointment_status'], 'overdue is derived, the stored status is unchanged');
        $this->assertSame('active', $s['session_status']);

        // The connection drops and comes back 10 minutes over: allowed.
        $this->assertTrue($s['can_join']);
        $this->video()->issueJoinToken($this->a1->fresh('videoSession'), $this->doctor);

        Sanctum::actingAs($this->doctor);
        $this->getJson("/api/v1/doctor/appointments/{$this->a1->id}")->assertJsonPath('data.lifecycle.value', 'overdue')->assertJsonPath('data.overdue', true);
    }

    // --- overrun workflow ----------------------------------------------------------

    public function test_the_doctor_is_warned_once_when_the_booked_time_ends(): void
    {
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->doctor->notifications()->delete();

        $this->at('10:29');
        $this->artisan('consultations:monitor')->assertSuccessful();
        $this->assertSame(0, $this->doctor->notifications()->count(), 'not yet overdue');

        $this->at('10:31');
        $this->artisan('consultations:monitor');
        $this->artisan('consultations:monitor');

        $n = $this->doctor->notifications()->where('data->kind', 'consultation_overdue')->get();
        $this->assertCount(1, $n, 'one warning, however many times the scheduler runs');
        $this->assertStringContainsString('next patient', $n[0]->data['body']);
        $this->assertSame(1, $this->a1->events()->where('event_type', 'duration_expired')->count());
        $this->assertSame(AppointmentStatus::InProgress, $this->a1->fresh()->status, 'never auto-completed');
    }

    public function test_the_waiting_patient_is_told_once_their_slot_has_started_and_the_doctor_is_still_busy(): void
    {
        $this->patient2->notifications()->delete();
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->at('10:31');
        $this->artisan('consultations:monitor');
        // Back-to-back slots: the next patient's slot began at 10:30, so they are told as soon as the doctor runs over.
        $this->assertSame(1, $this->patient2->notifications()->where('data->kind', 'doctor_delayed')->count());

        $this->at('10:35');
        $this->artisan('consultations:monitor');
        $this->artisan('consultations:monitor');

        $n = $this->patient2->notifications()->where('data->kind', 'doctor_delayed')->get();
        $this->assertCount(1, $n);
        $this->assertSame("/patient/appointment/{$this->a2->id}", $n[0]->data['route']);
        $this->assertStringContainsString('running late', $n[0]->data['title']);
        $this->assertSame(1, $this->doctor->notifications()->where('data->kind', 'next_patient_waiting')->count());

        Sanctum::actingAs($this->patient2);
        $this->getJson("/api/v1/appointments/{$this->a2->id}")->assertOk()
            ->assertJsonPath('data.delay.delayed', true)->assertJsonPath('data.delay.minutes', 1);
    }

    public function test_the_doctors_panel_shows_the_next_patient_and_their_waiting_status(): void
    {
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->at('10:25');
        $this->connect($this->patient2, $this->a2); // next patient joins their room early
        $this->at('10:36');

        Sanctum::actingAs($this->doctor);
        $d = $this->getJson("/api/v1/doctor/appointments/{$this->a1->id}/overrun")->assertOk()->json('data');

        $this->assertTrue($d['overdue']);
        $this->assertSame(6, $d['minutes_over']);
        $this->assertSame($this->a2->id, $d['next']['appointment_id']);
        $this->assertSame($this->patient2->name, $d['next']['patient_name']);
        $this->assertTrue($d['next']['waiting']);
        $this->assertSame(-6, $d['next']['minutes_until_start']);
        $this->assertSame(['continue', 'complete', 'reschedule_next'], $d['actions']);
    }

    public function test_continue_gives_the_next_patient_an_estimate_without_moving_anyone(): void
    {
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->at('10:36');

        Sanctum::actingAs($this->doctor);
        $this->postJson("/api/v1/doctor/appointments/{$this->a1->id}/overrun/continue", ['extra_minutes' => 10])->assertOk()
            ->assertJsonPath('data.next.delay_minutes', 16)->assertJsonPath('data.next.delay_notified', true);

        $a2 = $this->a2->fresh();
        $this->assertTrue($a2->estimated_start_at->equalTo($this->slot(3, '10:46')));
        $this->assertTrue($a2->starts_at->equalTo($this->slot(3, '10:30')), 'the next appointment is NOT moved');
        $this->assertSame(AppointmentStatus::Confirmed, $a2->status);
        $this->assertSame(1, $this->patient2->notifications()->where('data->kind', 'doctor_delayed')->count());
        $this->assertSame(1, $this->a1->events()->where('event_type', 'overrun_continued')->count());

        $this->postJson("/api/v1/doctor/appointments/{$this->a1->id}/overrun/continue", ['extra_minutes' => 2])->assertStatus(422);
    }

    public function test_the_doctor_can_move_the_next_patient_and_it_is_audited_and_announced(): void
    {
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->at('10:36');
        $newStart = $this->slot(4, '11:00');

        Sanctum::actingAs($this->doctor);
        $res = $this->postJson("/api/v1/doctor/appointments/{$this->a1->id}/overrun/reschedule-next", ['starts_at' => $newStart->toIso8601String()])->assertOk();

        $moved = Appointment::findOrFail($res->json('data.id'));
        $this->assertTrue($moved->starts_at->equalTo($newStart));
        $this->assertSame($this->patient2->id, $moved->patient_id);
        $this->assertSame(AppointmentStatus::Rescheduled, $this->a2->fresh()->status);
        $this->assertSame(AppointmentStatus::Confirmed, $moved->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'appointment.rescheduled_for_overrun']);
        $this->assertSame(1, $this->a1->events()->where('event_type', 'overrun_next_rescheduled')->count());
        $this->assertGreaterThan(0, $this->patient2->notifications()->where('data->kind', 'rescheduled')->count());
    }

    public function test_moving_the_next_patient_cannot_overwrite_another_appointment(): void
    {
        $third = app(BookingService::class)->book($this->patient(), $this->doctor, $this->slot(3, '11:00'), ConsultationMode::Video);
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->at('10:36');

        Sanctum::actingAs($this->doctor);
        $this->postJson("/api/v1/doctor/appointments/{$this->a1->id}/overrun/reschedule-next", ['starts_at' => $this->slot(3, '11:00')->toIso8601String()])
            ->assertStatus(409)->assertJsonPath('error.code', 'slot_unavailable');

        $this->assertSame(AppointmentStatus::Confirmed, $this->a2->fresh()->status, 'nothing moved');
        $this->assertSame(AppointmentStatus::Confirmed, $third->fresh()->status);
    }

    public function test_a_doctor_cannot_use_the_overrun_tools_on_someone_elses_appointment(): void
    {
        $other = $this->doctor();
        Sanctum::actingAs($other);

        $this->getJson("/api/v1/doctor/appointments/{$this->a1->id}/overrun")->assertNotFound();
        $this->postJson("/api/v1/doctor/appointments/{$this->a1->id}/overrun/continue", ['extra_minutes' => 10])->assertNotFound();
        $this->postJson("/api/v1/doctor/appointments/{$this->a1->id}/overrun/reschedule-next", ['starts_at' => $this->slot(4, '11:00')->toIso8601String()])->assertNotFound();

        Sanctum::actingAs($this->patient);
        $this->getJson("/api/v1/doctor/appointments/{$this->a1->id}/overrun")->assertForbidden();
    }

    public function test_doctors_still_cannot_reschedule_in_the_normal_way(): void
    {
        Sanctum::actingAs($this->doctor);
        $this->expectException(\App\Exceptions\BookingRuleException::class);
        app(BookingService::class)->reschedule($this->a2, $this->doctor, $this->slot(4, '12:00'));
    }

    public function test_a_delayed_patient_may_reschedule_without_the_usual_notice_period(): void
    {
        $this->at('10:00');
        $this->connect($this->doctor);
        $this->at('10:36');
        $this->artisan('consultations:monitor');
        $this->assertNotNull($this->a2->fresh()->delay_notified_at);

        Sanctum::actingAs($this->patient2);
        $this->getJson("/api/v1/appointments/{$this->a2->id}")->assertJsonPath('data.actions.can_reschedule', true);
        $this->postJson("/api/v1/appointments/{$this->a2->id}/reschedule", ['starts_at' => $this->slot(4, '12:00')->toIso8601String()])->assertOk();
    }

    public function test_the_overrun_stages_do_not_run_for_a_consultation_that_never_started(): void
    {
        $this->at('10:40');
        $this->artisan('consultations:monitor')->assertSuccessful();

        $this->assertSame(0, $this->doctor->notifications()->where('data->kind', 'consultation_overdue')->count());
        $this->assertNull($this->a1->fresh()->overrun_notified_at);
        $this->assertSame(['warned' => 0, 'delayed' => 0], app(ConsultationOverrunService::class)->monitor());
    }
}
