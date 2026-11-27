<?php

namespace Tests\Feature;

use App\Enums\ConsultationMode;
use App\Models\DeviceToken;
use App\Models\Permission;
use App\Notifications\AppointmentNotification;
use App\Services\BookingService;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Regression tests for the findings of the independent security review. */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_supplied_names_cannot_inject_markdown_links_into_emails(): void
    {
        $patient = $this->patient(['name' => '[Verify your account](https://evil.example)']);
        $doctor = $this->doctor();
        $a = app(BookingService::class)->book($patient, $doctor, $this->slot(3, '10:00'), ConsultationMode::Video);

        $html = (string) (new AppointmentNotification('booked', $a))->toMail($doctor)->render();

        $this->assertStringNotContainsString('href="https://evil.example"', $html);
        $this->assertStringContainsString('Verify your account', $html, 'the text is still shown, just not as a link');
    }

    public function test_an_admin_cannot_grant_permissions_they_do_not_hold(): void
    {
        $this->seed(PlatformSeeder::class);
        $limited = $this->admin(false);
        $limited->permissions()->attach(Permission::whereIn('key', ['admins.create', 'reports.view'])->pluck('id'));
        $this->actingAs($limited);

        $this->post('/admin/admins', [
            'name' => 'Escalated', 'email' => 'esc@example.com', 'password' => 'Temp-Password-1',
            'permissions' => ['doctors.view', 'settings.view'],
        ])->assertSessionHasErrors('permissions.0');
        $this->assertDatabaseMissing('users', ['email' => 'esc@example.com']);

        $this->post('/admin/admins', [
            'name' => 'Fine', 'email' => 'fine@example.com', 'password' => 'Temp-Password-1',
            'permissions' => ['reports.view'],
        ])->assertRedirect('/admin/admins');
    }

    public function test_the_admin_dashboard_hides_patient_names_from_admins_without_appointment_access(): void
    {
        $this->seed(PlatformSeeder::class);
        $patient = $this->patient(['name' => 'Priya Visible']);
        app(BookingService::class)->book($patient, $this->doctor(), $this->slot(3, '10:00'), ConsultationMode::Video);

        $nobody = $this->admin(false);
        $this->actingAs($nobody)->get('/admin')->assertOk()->assertDontSee('Priya Visible');

        $this->app['auth']->forgetGuards();
        $manager = $this->admin(false);
        $manager->permissions()->attach(Permission::where('key', 'manage_appointments')->pluck('id'));
        $this->actingAs($manager)->get('/admin')->assertOk()->assertSee('Priya Visible');
    }

    public function test_logging_out_removes_this_devices_push_token_only(): void
    {
        $patient = $this->patient();
        DeviceToken::create(['user_id' => $patient->id, 'token' => 'this-phone', 'platform' => 'android']);
        DeviceToken::create(['user_id' => $patient->id, 'token' => 'other-phone', 'platform' => 'android']);

        Sanctum::actingAs($patient);
        $this->postJson('/api/v1/auth/logout', ['device_token' => 'this-phone'])->assertOk();

        $this->assertDatabaseMissing('device_tokens', ['token' => 'this-phone']);
        $this->assertDatabaseHas('device_tokens', ['token' => 'other-phone']);
    }

    public function test_list_endpoints_reject_an_unbounded_page_size(): void
    {
        Sanctum::actingAs($this->patient());

        $this->getJson('/api/v1/notifications?per_page=100000')->assertUnprocessable();
        $this->getJson('/api/v1/appointments/history?per_page=100000')->assertUnprocessable();
        $this->getJson('/api/v1/notifications?per_page=20')->assertOk();
    }

    public function test_unknown_accounts_take_the_same_login_path_as_wrong_passwords(): void
    {
        // Behavioural check (timing itself isn't asserted): unknown email, wrong password, and a passwordless
        // invited doctor all produce the identical generic error.
        $doctor = $this->doctor();
        $doctor->forceFill(['password' => null, 'status' => 'invited'])->save();
        $patient = $this->patient();

        $bodies = collect([
            ['email' => 'nobody@example.com', 'password' => 'whatever-1'],
            ['email' => $patient->email, 'password' => 'wrong-password-1'],
            ['email' => $doctor->email, 'password' => 'whatever-1'],
        ])->map(fn ($c) => $this->postJson('/api/v1/auth/login', $c)->assertStatus(422)->json('errors.email.0'))->unique();

        $this->assertCount(1, $bodies);
    }
}
