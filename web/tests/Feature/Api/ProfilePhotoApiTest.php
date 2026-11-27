<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfilePhotoApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_a_patient_sets_replaces_and_removes_their_own_photo(): void
    {
        $patient = $this->patient();
        Sanctum::actingAs($patient);

        $first = $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 300, 300)])
            ->assertOk()->assertJsonPath('data.role', 'patient');
        $url = $first->json('data.photo_url');
        $this->assertNotNull($url);
        $path = $patient->fresh()->customerProfile->profile_photo;
        Storage::disk('public')->assertExists($path);
        $this->assertStringStartsWith('patients/', $path);

        $second = $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('new.png', 200, 200)])->assertOk();
        $this->assertNotSame($url, $second->json('data.photo_url'));
        Storage::disk('public')->assertMissing($path); // the old file is deleted

        $this->deleteJson('/api/v1/me/photo')->assertOk()->assertJsonPath('data.photo_url', null);
        $this->assertNull($patient->fresh()->customerProfile->profile_photo);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_doctor_sets_their_own_photo_and_it_shows_on_their_profile_and_appointments(): void
    {
        $doctor = $this->doctor();
        Sanctum::actingAs($doctor);

        $res = $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('dr.webp', 400, 400)])->assertOk();
        $url = $res->json('data.photo_url');
        $this->assertNotNull($url);
        $this->assertSame($url, $res->json('data.doctor.photo_url'), 'the public doctor card carries the same photo');
        $this->assertStringStartsWith('doctors/', $doctor->fresh()->doctorProfile->profile_photo);
        $this->getJson('/api/v1/me')->assertJsonPath('data.photo_url', $url);
    }

    public function test_only_real_small_images_are_accepted(): void
    {
        Sanctum::actingAs($this->patient());

        $this->postJson('/api/v1/me/photo', [])->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->create('shell.php', 10, 'text/x-php')])
            ->assertUnprocessable();
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('huge.jpg', 600, 600)->size(4000)])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_it_needs_a_signed_in_user_and_one_user_cannot_touch_anothers_photo(): void
    {
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('a.jpg')])->assertUnauthorized();

        $a = $this->patient();
        $b = $this->patient();
        Sanctum::actingAs($a);
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('a.jpg')])->assertOk();
        $this->assertNull($b->fresh()->customerProfile?->profile_photo);
    }

    public function test_the_counterpart_photo_appears_in_appointments_and_notes_without_contact_details(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $appointment = app(\App\Services\BookingService::class)->book($patient, $doctor, $this->slot(1, '10:00'), \App\Enums\ConsultationMode::Video);

        Sanctum::actingAs($doctor);
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('d.jpg')])->assertOk();
        Sanctum::actingAs($patient);
        $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('p.jpg')])->assertOk();

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($patient);
        $this->getJson("/api/v1/appointments/{$appointment->id}")->assertOk()
            ->assertJsonPath('data.doctor.photo_url', fn ($u) => is_string($u) && str_contains($u, '/doctors/'));

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($doctor);
        $res = $this->getJson("/api/v1/doctor/appointments/{$appointment->id}")->assertOk();
        $this->assertStringContainsString('/patients/', $res->json('data.patient.photo_url'));
        $this->assertArrayNotHasKey('email', $res->json('data.patient'));
    }
}
