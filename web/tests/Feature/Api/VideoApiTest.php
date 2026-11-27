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

class VideoApiTest extends TestCase
{
    use RefreshDatabase;

    private $doctor;

    private $patient;

    private Appointment $appointment;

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

    private function as($user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);
    }

    public function test_participants_receive_scoped_short_lived_credentials_inside_the_window(): void
    {
        $this->at('09:55');

        $this->as($this->patient);
        $patientCreds = $this->postJson("/api/v1/appointments/{$this->appointment->id}/join-token")
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.provider', 'agora')->assertJsonPath('data.app_id', 'app-id-123')
            ->assertJsonPath('data.uid', $this->patient->id)->json('data');

        $this->as($this->doctor);
        $doctorCreds = $this->postJson("/api/v1/appointments/{$this->appointment->id}/join-token")->assertOk()->json('data');

        $this->assertSame($patientCreds['channel'], $doctorCreds['channel'], 'both join the same room');
        $this->assertStringStartsWith('room_', $patientCreds['channel']);
        $this->assertNotSame($patientCreds['token'], $doctorCreds['token']);
        $this->assertLessThanOrEqual(3600 + 5, $patientCreds['expires_at'] - time());
        $this->assertStringNotContainsString('cert-456', json_encode([$patientCreds, $doctorCreds]));
    }

    public function test_join_status_reports_waiting_room_presence_and_the_mobile_client_is_recorded(): void
    {
        $this->at('10:00');
        $base = "/api/v1/appointments/{$this->appointment->id}";

        $this->as($this->patient);
        $this->getJson("$base/join-status")->assertOk()
            ->assertJsonPath('data.other_party_present', false)
            ->assertJsonPath('data.session_status', 'scheduled');

        $this->as($this->doctor);
        $this->withHeaders(['X-Client-Platform' => 'ios'])->postJson("$base/join-token")->assertOk();
        $this->withHeaders(['X-Client-Platform' => 'ios'])->postJson("$base/session-start")->assertOk();

        $this->as($this->patient);
        $this->getJson("$base/join-status")->assertOk()->assertJsonPath('data.other_party_present', true);

        $this->assertDatabaseHas('video_session_events', ['type' => 'joined', 'client' => 'ios', 'user_id' => $this->doctor->id]);

        $this->as($this->doctor);
        $this->postJson("$base/session-end")->assertOk()->assertJsonPath('data.end_reason', 'doctor_ended');
    }

    public function test_room_ids_are_unique_and_not_guessable_from_appointment_ids(): void
    {
        $other = app(BookingService::class)->book($this->patient(), $this->doctor, $this->slot(3, '11:00'), ConsultationMode::Video);

        $a = $this->appointment->videoSession->provider_room_id;
        $b = $other->videoSession->provider_room_id;

        $this->assertNotSame($a, $b);
        // "room_" + 128 bits of randomness, hex encoded.
        $this->assertMatchesRegularExpression('/^room_[0-9a-f]{32}$/', $a);
        $this->assertMatchesRegularExpression('/^room_[0-9a-f]{32}$/', $b);
        // Not a hash/encoding of the sequential appointment id an attacker could enumerate.
        foreach (['md5', 'sha1'] as $algo) {
            $this->assertNotSame('room_'.substr(hash($algo, (string) $this->appointment->id), 0, 32), $a);
        }
    }

    public function test_nobody_else_can_get_credentials_or_see_join_status(): void
    {
        $this->at('09:55');

        foreach ([$this->patient(), $this->doctor(), $this->admin()] as $outsider) {
            $this->as($outsider);
            $this->postJson("/api/v1/appointments/{$this->appointment->id}/join-token")->assertNotFound();
            $this->getJson("/api/v1/appointments/{$this->appointment->id}/join-status")->assertNotFound();
            $this->postJson("/api/v1/appointments/{$this->appointment->id}/session-start")->assertNotFound();
            $this->postJson("/api/v1/appointments/{$this->appointment->id}/session-end")->assertNotFound();
        }

        $this->assertSame('scheduled', $this->appointment->videoSession->fresh()->status->value);
    }

    public function test_join_is_refused_outside_the_window_with_a_reason(): void
    {
        $this->as($this->patient);

        $this->at('09:00');
        $this->postJson("/api/v1/appointments/{$this->appointment->id}/join-token")->assertForbidden()->assertJsonPath('error.code', 'cannot_join');
        $this->getJson("/api/v1/appointments/{$this->appointment->id}/join-status")->assertOk()
            ->assertJsonPath('data.can_join', false)->assertJsonPath('data.video_configured', true);

        $this->at('09:50');
        $this->postJson("/api/v1/appointments/{$this->appointment->id}/join-token")->assertOk();

        $this->at('11:00'); // booked end 10:30 + 30 min grace
        $this->postJson("/api/v1/appointments/{$this->appointment->id}/join-token")->assertOk();

        $this->at('11:01');
        $this->postJson("/api/v1/appointments/{$this->appointment->id}/join-token")->assertForbidden();
    }

    public function test_cancelled_appointments_cannot_be_joined(): void
    {
        $this->at('09:55');
        app(BookingService::class)->cancel($this->appointment, $this->doctor, 'Emergency');

        $this->as($this->patient);
        $this->postJson("/api/v1/appointments/{$this->appointment->id}/join-token")->assertForbidden();
    }

    public function test_unconfigured_provider_returns_503_and_never_a_fake_token(): void
    {
        config(['doctorapp.video.agora.app_id' => null, 'doctorapp.video.agora.app_certificate' => null]);
        $this->at('09:55');
        $this->as($this->patient);

        $res = $this->postJson("/api/v1/appointments/{$this->appointment->id}/join-token")->assertStatus(503);
        $this->assertStringContainsString('pending configuration', $res->json('message'));
        $this->assertArrayNotHasKey('data', $res->json());

        $this->getJson('/api/v1/config')->assertJsonPath('data.video.configured', false);
    }

    public function test_session_lifecycle_over_the_api(): void
    {
        $this->at('10:00');

        $this->as($this->patient);
        // Starting without ever having joined the room is refused.
        $this->postJson("/api/v1/appointments/{$this->appointment->id}/session-start")->assertStatus(409)->assertJsonPath('error.code', 'token_required');
        $this->postJson("/api/v1/appointments/{$this->appointment->id}/join-token")->assertOk();
        $this->postJson("/api/v1/appointments/{$this->appointment->id}/session-start")->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame(AppointmentStatus::InProgress, $this->appointment->fresh()->status);

        $this->as($this->doctor);
        $this->postJson("/api/v1/appointments/{$this->appointment->id}/join-token")->assertOk();
        $this->postJson("/api/v1/appointments/{$this->appointment->id}/session-start")->assertOk();

        $this->at('10:25');
        $this->postJson("/api/v1/appointments/{$this->appointment->id}/session-end")
            ->assertOk()->assertJsonPath('data.status', 'ended')->assertJsonPath('data.duration_seconds', 1500);

        // The doctor then records the outcome.
        $this->patchJson("/api/v1/doctor/appointments/{$this->appointment->id}/status", ['outcome' => 'completed'])
            ->assertOk()->assertJsonPath('data.status.value', 'completed');
    }

    public function test_session_start_requires_the_join_window(): void
    {
        $this->at('09:00');
        $this->as($this->patient);

        $this->postJson("/api/v1/appointments/{$this->appointment->id}/session-start")->assertForbidden();
    }
}
