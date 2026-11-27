<?php

namespace Tests\Feature\Video;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Enums\VideoSessionStatus;
use App\Models\Appointment;
use App\Services\BookingService;
use App\Services\Video\VideoService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The consultation audit trail, waiting-room presence, and stale-session closing. Provider is not contacted (no real SDK here). */
class VideoSessionTrailTest extends TestCase
{
    use RefreshDatabase;

    private Appointment $appointment;

    private $doctor;

    private $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['doctorapp.video.agora.app_id' => 'app-id-123', 'doctorapp.video.agora.app_certificate' => 'cert-456']);

        $this->doctor = $this->doctor();
        $this->patient = $this->patient();
        $this->appointment = app(BookingService::class)->book($this->patient, $this->doctor, $this->slot(3, '10:00'), ConsultationMode::Video);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(string $hm): void
    {
        CarbonImmutable::setTestNow($this->slot(3, $hm));
    }

    private function video(): VideoService
    {
        return app(VideoService::class);
    }

    private function types(): array
    {
        return $this->appointment->videoSession->fresh()->events()->orderBy('id')->get()
            ->map(fn ($e) => $e->user_id === null ? $e->type : "{$e->type}:{$e->client}")->all();
    }

    public function test_token_join_and_leave_are_recorded_with_the_client_platform(): void
    {
        $this->at('10:00');

        $this->video()->issueJoinToken($this->appointment, $this->patient, 'android');
        $this->video()->start($this->appointment, $this->patient, 'android');
        $this->at('10:05');
        $this->video()->end($this->appointment, $this->patient, 'android');

        $this->assertSame(['token_issued:android', 'joined:android', 'left:android'], $this->types());
    }

    public function test_unknown_client_labels_are_stored_as_web(): void
    {
        $this->at('10:00');
        $this->video()->issueJoinToken($this->appointment, $this->patient, "<script>alert(1)</script>");

        $this->assertSame(['token_issued:web'], $this->types());
    }

    public function test_coming_back_is_a_reconnect_and_reopens_the_session(): void
    {
        $this->at('10:00');
        $this->video()->issueJoinToken($this->appointment, $this->doctor, 'web');
        $this->video()->start($this->appointment, $this->doctor, 'web');
        $this->at('10:10');
        $ended = $this->video()->end($this->appointment, $this->doctor, 'web');
        $this->assertSame('doctor_ended', $ended->end_reason);

        $this->at('10:12');
        $this->video()->issueJoinToken($this->appointment, $this->doctor, 'web');
        $again = $this->video()->start($this->appointment, $this->doctor, 'web');

        $this->assertSame(VideoSessionStatus::Active, $again->status);
        $this->assertNull($again->end_reason);
        $this->assertContains('reconnected:web', $this->types());
    }

    public function test_a_patient_leaving_alone_keeps_the_session_open_for_a_reconnect(): void
    {
        $this->at('10:00');
        foreach ([$this->patient, $this->doctor] as $u) {
            $this->video()->issueJoinToken($this->appointment, $u);
            $this->video()->start($this->appointment, $u);
        }
        $this->at('10:10');
        $session = $this->video()->end($this->appointment, $this->patient);

        $this->assertSame(VideoSessionStatus::Active, $session->status);
        $this->assertNull($session->end_reason);
    }

    public function test_waiting_room_presence_follows_the_other_participant(): void
    {
        $this->at('10:00');
        $this->assertFalse($this->video()->joinStatus($this->appointment->fresh('videoSession'), $this->patient)['other_party_present']);

        $this->video()->issueJoinToken($this->appointment, $this->doctor);
        $this->video()->start($this->appointment, $this->doctor);

        $forPatient = $this->video()->joinStatus($this->appointment->fresh('videoSession'), $this->patient);
        $this->assertTrue($forPatient['other_party_present']);
        $this->assertSame('active', $forPatient['session_status']);
        // The doctor does not see themself as "the other party".
        $this->assertFalse($this->video()->joinStatus($this->appointment->fresh('videoSession'), $this->doctor)['other_party_present']);

        $this->at('10:05');
        $this->video()->end($this->appointment, $this->doctor);
        $this->assertFalse($this->video()->joinStatus($this->appointment->fresh('videoSession'), $this->patient)['other_party_present']);
    }

    public function test_stale_active_sessions_are_closed_but_the_appointment_status_is_left_alone(): void
    {
        $this->at('10:00');
        $this->video()->issueJoinToken($this->appointment, $this->patient);
        $this->video()->start($this->appointment, $this->patient);

        // The appointment ends 10:30; the grace period (room for an overrunning consultation) runs to 11:00.
        $this->at('10:59');
        $this->assertSame(0, $this->video()->closeStale());

        $this->at('11:01');
        $this->assertSame(1, $this->video()->closeStale());

        $session = $this->appointment->videoSession->fresh();
        $this->assertSame(VideoSessionStatus::Ended, $session->status);
        $this->assertSame('stale', $session->end_reason);
        $this->assertContains('closed_stale', $this->types());
        $this->assertSame(AppointmentStatus::InProgress, $this->appointment->fresh()->status, 'completing or no-show is the doctor\'s decision');

        // Idempotent.
        $this->assertSame(0, $this->video()->closeStale());
    }

    public function test_the_close_stale_command_runs(): void
    {
        $this->artisan('video:close-stale')->expectsOutputToContain('Closed 0 stale video session(s).')->assertSuccessful();
    }
}
