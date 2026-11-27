<?php

namespace Tests\Feature\Api;

use App\Enums\ConsultationMode;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminMobileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_with_matching_role_succeeds(): void
    {
        $admin = $this->admin();

        $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'password', 'role' => 'admin'])
            ->assertOk()->assertJsonPath('user.role', 'admin');
    }

    public function test_login_through_the_wrong_door_is_refused_with_the_generic_message(): void
    {
        $patient = $this->patient();

        foreach (['admin', 'doctor'] as $door) {
            $this->postJson('/api/v1/auth/login', ['email' => $patient->email, 'password' => 'password', 'role' => $door])
                ->assertStatus(422)
                ->assertJsonValidationErrors('email')
                ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');
        }
    }

    public function test_unknown_role_value_is_rejected(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'a@b.co', 'password' => 'x', 'role' => 'superuser'])
            ->assertStatus(422)->assertJsonValidationErrors('role');
    }

    public function test_admin_dashboard_returns_stats_and_upcoming(): void
    {
        $this->travelTo($this->slot(0, '08:00'));
        app(BookingService::class)->book($this->patient(), $this->doctor(), $this->slot(2, '10:00'), ConsultationMode::Video);
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/v1/admin/dashboard')->assertOk()
            ->assertJsonPath('stats.active_doctors', 1)
            ->assertJsonCount(1, 'upcoming')
            ->assertJsonStructure(['stats' => ['total', 'patients', 'today'], 'timezone', 'permissions', 'upcoming' => [['reference', 'patient' => ['name']]]]);
    }

    public function test_patients_and_doctors_cannot_use_admin_endpoints(): void
    {
        Sanctum::actingAs($this->patient());
        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->getJson('/api/v1/admin/appointments')->assertForbidden();

        Sanctum::actingAs($this->doctor());
        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
    }

    public function test_admin_without_appointment_permission_gets_no_patient_data(): void
    {
        $this->travelTo($this->slot(0, '08:00'));
        app(BookingService::class)->book($this->patient(), $this->doctor(), $this->slot(2, '10:00'), ConsultationMode::Video);
        Sanctum::actingAs($this->admin(false));

        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonCount(0, 'upcoming');
        $this->getJson('/api/v1/admin/appointments')->assertForbidden();
    }

    public function test_admin_lists_and_filters_appointments(): void
    {
        $this->travelTo($this->slot(0, '08:00'));
        $p = $this->patient(['name' => 'Zed Patient']);
        app(BookingService::class)->book($p, $this->doctor(), $this->slot(2, '10:00'), ConsultationMode::Video);
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/v1/admin/appointments')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/appointments?q=Zed')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/appointments?q=Nobody')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/appointments?status=cancelled')->assertOk()->assertJsonCount(0, 'data');
    }
}
