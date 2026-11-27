<?php

namespace Tests\Feature\Video;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Enums\VideoSessionStatus;
use App\Exceptions\BookingRuleException;
use App\Models\Appointment;
use App\Services\BookingService;
use App\Services\Video\VideoService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VideoServiceTest extends TestCase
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

    private function at(string $hm): void
    {
        CarbonImmutable::setTestNow($this->slot(3, $hm));
    }

    private function video(): VideoService
    {
        return app(VideoService::class);
    }

    public function test_join_window_opens_ten_minutes_before_and_closes_thirty_minutes_after_the_booked_end(): void
    {
        $w = $this->video()->joinWindow($this->appointment);

        $this->assertTrue($w['opens_at']->equalTo($this->slot(3, '09:50')));
        $this->assertTrue($w['closes_at']->equalTo($this->slot(3, '11:00')), 'one closing rule: booked end 10:30 + 30 min grace');
    }

    public function test_cannot_join_before_the_window_opens(): void
    {
        $this->at('09:49');
        $status = $this->video()->joinStatus($this->appointment, $this->patient);

        $this->assertFalse($status['can_join']);
        $this->assertStringContainsString('opens at 9:50 AM', $status['reason']);

        $this->expectException(BookingRuleException::class);
        $this->video()->issueJoinToken($this->appointment, $this->patient);
    }

    public function test_cannot_join_after_the_window_closes(): void
    {
        $this->at('11:01'); // closes 11:00 (booked end 10:30 + 30 min grace)

        $this->expectExceptionMessage('join window for this consultation has closed');
        $this->video()->issueJoinToken($this->appointment, $this->doctor);
    }

    public function test_participants_get_a_token_for_the_same_private_room(): void
    {
        $this->at('09:55');

        $doctorCreds = $this->video()->issueJoinToken($this->appointment, $this->doctor);
        $patientCreds = $this->video()->issueJoinToken($this->appointment, $this->patient);

        $this->assertSame($this->appointment->videoSession->provider_room_id, $doctorCreds['channel']);
        $this->assertSame($doctorCreds['channel'], $patientCreds['channel']);
        $this->assertSame($this->doctor->id, $doctorCreds['uid']);
        $this->assertSame($this->patient->id, $patientCreds['uid']);
        $this->assertNotSame($doctorCreds['token'], $patientCreds['token']);
        $this->assertSame('agora', $doctorCreds['provider']);
        $this->assertArrayNotHasKey('app_certificate', $doctorCreds);
        $this->assertStringNotContainsString('cert-456', json_encode($doctorCreds));
    }

    public function test_strangers_and_other_doctors_cannot_get_a_token(): void
    {
        $this->at('09:55');

        foreach ([$this->patient(), $this->doctor(), $this->admin()] as $outsider) {
            try {
                $this->video()->issueJoinToken($this->appointment, $outsider);
                $this->fail('outsider got a token');
            } catch (BookingRuleException $e) {
                $this->assertSame('cannot_join', $e->errorCode);
            }
        }
    }

    public function test_cancelled_or_non_video_appointments_cannot_be_joined(): void
    {
        $this->at('09:55');
        app(BookingService::class)->cancel($this->appointment, $this->doctor, 'Emergency');

        $this->expectExceptionMessage('Cancelled and cannot be joined');
        $this->video()->issueJoinToken($this->appointment->fresh(), $this->patient);
    }

    public function test_missing_provider_credentials_report_pending_configuration_instead_of_faking_success(): void
    {
        config(['doctorapp.video.agora.app_id' => null, 'doctorapp.video.agora.app_certificate' => null]);
        $this->at('09:55');

        $status = $this->video()->joinStatus($this->appointment, $this->patient);
        $this->assertFalse($status['can_join']);
        $this->assertFalse($status['video_configured']);
        $this->assertStringContainsString('pending configuration', $status['reason']);

        try {
            $this->video()->issueJoinToken($this->appointment, $this->patient);
            $this->fail('must not issue credentials');
        } catch (BookingRuleException $e) {
            $this->assertSame(503, $e->status);
        }
    }

    public function test_session_lifecycle_moves_appointment_to_in_progress_and_ends_when_doctor_leaves(): void
    {
        $this->at('10:00');

        $this->video()->issueJoinToken($this->appointment, $this->patient);
        $this->video()->start($this->appointment, $this->patient);
        $this->assertSame(AppointmentStatus::InProgress, $this->appointment->fresh()->status);

        $this->at('10:01');
        $this->video()->issueJoinToken($this->appointment, $this->doctor);
        $session = $this->video()->start($this->appointment, $this->doctor);
        $this->assertSame(VideoSessionStatus::Active, $session->status);
        $this->assertNotNull($session->patient_joined_at);
        $this->assertNotNull($session->doctor_joined_at);

        // Patient dropping alone does not end the session...
        $this->at('10:10');
        $this->assertSame(VideoSessionStatus::Active, $this->video()->end($this->appointment, $this->patient)->status);

        // ...the doctor leaving does, and duration is recorded.
        $this->at('10:20');
        $ended = $this->video()->end($this->appointment, $this->doctor);
        $this->assertSame(VideoSessionStatus::Ended, $ended->status);
        $this->assertSame(20 * 60, $ended->duration_seconds);

        // Appointment awaits the doctor's outcome; it is not auto-completed.
        $this->assertSame(AppointmentStatus::InProgress, $this->appointment->fresh()->status);
    }

    public function test_a_session_cannot_be_started_without_having_been_issued_a_join_token(): void
    {
        $this->at('10:00');

        try {
            $this->video()->start($this->appointment, $this->patient);
            $this->fail('presence must not be claimable without a token');
        } catch (BookingRuleException $e) {
            $this->assertSame('token_required', $e->errorCode);
        }

        // Nothing changed: the appointment can still be cancelled or rescheduled by the patient.
        $this->assertSame(AppointmentStatus::Confirmed, $this->appointment->fresh()->status);
        $this->assertNull($this->appointment->videoSession->fresh()->patient_joined_at);
    }

    public function test_join_tokens_never_outlive_the_appointment_by_more_than_the_grace_period(): void
    {
        config(['doctorapp.video.token_ttl_seconds' => 86400]);
        $this->at('10:29'); // inside the join window (it closes at 11:00)

        $creds = $this->video()->issueJoinToken($this->appointment, $this->patient);

        // ends 10:30 + 30 min grace (so an overrunning call can reconnect) = 11:00, i.e. 31 minutes from now, not the configured 24 hours. (The token builder stamps real wall-clock time, hence time() rather than now().)
        $this->assertLessThanOrEqual(31 * 60 + 5, $creds['expires_at'] - time());
        $this->assertGreaterThan(25 * 60, $creds['expires_at'] - time());
    }

    public function test_session_cannot_be_ended_before_it_started(): void
    {
        $this->at('10:00');

        $this->expectException(BookingRuleException::class);
        $this->video()->end($this->appointment, $this->doctor);
    }
}
