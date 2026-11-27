<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use App\Notifications\ResetPasswordNotification as ResetPassword;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    private function register(array $override = [])
    {
        return $this->postJson('/api/v1/auth/register', array_merge([
            'name' => 'Priya Sharma',
            'email' => 'priya@example.com',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'accept_terms' => true,
            'device_name' => 'pixel-7',
        ], $override));
    }

    public function test_patient_can_register_and_receives_token_role_and_permissions(): void
    {
        $this->register()
            ->assertCreated()
            ->assertJsonPath('user.role', 'patient')
            ->assertJsonPath('user.permissions', [])
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure(['token', 'expires_at', 'user' => ['id', 'name', 'email', 'role', 'status']]);

        $this->assertDatabaseHas('users', ['email' => 'priya@example.com', 'role' => 'patient', 'status' => 'active']);
        $this->assertDatabaseHas('customer_profiles', ['user_id' => User::where('email', 'priya@example.com')->value('id')]);
    }

    public function test_registration_can_never_create_a_doctor_or_admin(): void
    {
        $this->register(['role' => 'admin', 'is_super_admin' => true, 'status' => 'active'])->assertCreated()
            ->assertJsonPath('user.role', 'patient');

        $user = User::where('email', 'priya@example.com')->first();
        $this->assertSame(Role::Patient, $user->role);
        $this->assertFalse($user->is_super_admin);
    }

    public function test_registration_validates_input(): void
    {
        $this->register(['password' => 'short', 'password_confirmation' => 'short'])->assertJsonValidationErrors('password');
        $this->register(['accept_terms' => false])->assertJsonValidationErrors('accept_terms');
        $this->register(['email' => 'not-an-email'])->assertJsonValidationErrors('email');

        $this->patient(['email' => 'taken@example.com']);
        $this->register(['email' => 'taken@example.com'])->assertJsonValidationErrors('email');
    }

    public function test_login_returns_role_specific_payloads(): void
    {
        $this->seed(PlatformSeeder::class);
        $doctor = $this->doctor();
        $patient = $this->patient();
        $admin = $this->admin(false);
        $admin->permissions()->attach(\App\Models\Permission::whereIn('key', ['doctors.view', 'reports.view'])->pluck('id'));

        $this->postJson('/api/v1/auth/login', ['email' => $doctor->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.role', 'doctor')->assertJsonPath('user.doctor.consultation_fee', 500);

        $this->postJson('/api/v1/auth/login', ['email' => $patient->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.role', 'patient');

        $res = $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'password'])->assertOk();
        $this->assertEqualsCanonicalizing(['doctors.view', 'reports.view', 'manage_doctors', 'view_reports'], $res->json('user.permissions'));
    }

    public function test_bad_credentials_give_one_generic_error(): void
    {
        $patient = $this->patient();

        $wrongPassword = $this->postJson('/api/v1/auth/login', ['email' => $patient->email, 'password' => 'nope']);
        $unknownEmail = $this->postJson('/api/v1/auth/login', ['email' => 'ghost@example.com', 'password' => 'password']);

        $wrongPassword->assertStatus(422);
        $this->assertSame($wrongPassword->json('errors.email'), $unknownEmail->json('errors.email'));
    }

    public function test_inactive_and_invited_accounts_cannot_sign_in(): void
    {
        $inactive = User::factory()->patient()->inactive()->create();
        $this->postJson('/api/v1/auth/login', ['email' => $inactive->email, 'password' => 'password'])
            ->assertForbidden()->assertJsonPath('error.code', 'account_inactive');

        $invited = User::factory()->doctor()->create();
        $invited->forceFill(['status' => 'invited', 'password' => null])->save();
        $this->postJson('/api/v1/auth/login', ['email' => $invited->email, 'password' => 'anything'])
            ->assertStatus(422); // no password set: indistinguishable from bad credentials
    }

    public function test_deactivating_an_account_revokes_access_immediately(): void
    {
        $patient = $this->patient();
        $token = $patient->createToken('t')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/me')->assertOk();

        $patient->forceFill(['status' => 'inactive'])->save();
        $this->app['auth']->forgetGuards(); // each real request resolves the user afresh

        $this->withToken($token)->getJson('/api/v1/me')->assertForbidden()->assertJsonPath('error.code', 'account_inactive');
        $this->assertSame(0, $patient->tokens()->count());
    }

    public function test_unauthenticated_requests_get_401_json(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        $this->getJson('/api/v1/appointments')->assertUnauthorized();
        $this->getJson('/api/v1/doctor/appointments')->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $patient = $this->patient();
        $first = $patient->createToken('a')->plainTextToken;
        $patient->createToken('b');

        $this->withToken($first)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertSame(1, $patient->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($first)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_refresh_rotates_the_token(): void
    {
        $patient = $this->patient();
        $old = $patient->createToken('phone')->plainTextToken;

        $new = $this->withToken($old)->postJson('/api/v1/auth/refresh')->assertOk()->json('token');

        $this->assertNotSame($old, $new);
        $this->assertSame(1, $patient->tokens()->count());
    }

    public function test_expired_tokens_are_rejected(): void
    {
        $patient = $this->patient();
        $token = $patient->createToken('t', ['*'], now()->addMinute())->plainTextToken;

        \Carbon\CarbonImmutable::setTestNow(now()->addMinutes(2));

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_change_password_requires_current_password_and_signs_out_other_devices(): void
    {
        $patient = $this->patient();
        $current = $patient->createToken('current')->plainTextToken;
        $patient->createToken('other');

        $this->withToken($current)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'wrong', 'password' => 'NewSecret123', 'password_confirmation' => 'NewSecret123',
        ])->assertJsonValidationErrors('current_password');

        $this->withToken($current)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'password', 'password' => 'NewSecret123', 'password_confirmation' => 'NewSecret123',
        ])->assertOk();

        $this->assertSame(1, $patient->tokens()->count());
        $this->postJson('/api/v1/auth/login', ['email' => $patient->email, 'password' => 'NewSecret123'])->assertOk();
    }

    public function test_forced_password_change_blocks_everything_else(): void
    {
        $user = $this->patient();
        $user->forceFill(['must_change_password' => true])->save();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/appointments')->assertForbidden()->assertJsonPath('error.code', 'password_change_required');
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.must_change_password', true);
        $this->postJson('/api/v1/auth/change-password', [
            'current_password' => 'password', 'password' => 'NewSecret123', 'password_confirmation' => 'NewSecret123',
        ])->assertOk();
    }

    public function test_forgot_password_never_reveals_whether_an_email_exists(): void
    {
        Notification::fake();
        $patient = $this->patient();

        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => $patient->email]);
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ghost@example.com']);

        $known->assertOk();
        $this->assertSame($known->json(), $unknown->json());
        Notification::assertSentTo($patient, ResetPassword::class);
        Notification::assertCount(1);
    }

    public function test_reset_password_flow_works_once_and_revokes_tokens(): void
    {
        $patient = $this->patient();
        $patient->createToken('old');
        $token = Password::createToken($patient);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token, 'email' => $patient->email, 'password' => 'Brand-New-1', 'password_confirmation' => 'Brand-New-1',
        ])->assertOk();

        $this->assertSame(0, $patient->tokens()->count());
        $this->postJson('/api/v1/auth/login', ['email' => $patient->email, 'password' => 'Brand-New-1'])->assertOk();

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token, 'email' => $patient->email, 'password' => 'Another-One-2', 'password_confirmation' => 'Another-One-2',
        ])->assertStatus(422);
    }

    public function test_invited_doctors_do_not_get_reset_links_but_a_fresh_invitation(): void
    {
        Notification::fake();
        $doctor = $this->doctor();
        $doctor->forceFill(['status' => 'invited', 'invitation_nonce' => 'old'])->save();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $doctor->email])->assertOk();

        // No password exists to reset: they get a new set-password invitation instead (the older link stops working).
        Notification::assertNotSentTo($doctor, ResetPassword::class);
        Notification::assertSentTo($doctor, \App\Notifications\DoctorInvitationNotification::class);
        $this->assertNotSame('old', $doctor->fresh()->invitation_nonce);
    }

    public function test_login_is_rate_limited(): void
    {
        $patient = $this->patient();

        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/auth/login', ['email' => $patient->email, 'password' => 'wrong'])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', ['email' => $patient->email, 'password' => 'wrong'])->assertStatus(429);
    }

    public function test_device_tokens_can_be_registered_and_removed(): void
    {
        $patient = $this->patient();
        Sanctum::actingAs($patient);

        $this->postJson('/api/v1/devices', ['token' => 'fcm-token-abc', 'platform' => 'android'])->assertCreated();
        $this->assertDatabaseHas('device_tokens', ['user_id' => $patient->id, 'token' => 'fcm-token-abc']);

        // The same physical device signing in as someone else takes the token over.
        $other = $this->patient();
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/devices', ['token' => 'fcm-token-abc'])->assertCreated();
        $this->assertDatabaseHas('device_tokens', ['user_id' => $other->id, 'token' => 'fcm-token-abc']);

        $this->deleteJson('/api/v1/devices', ['token' => 'fcm-token-abc'])->assertOk();
        $this->assertDatabaseMissing('device_tokens', ['token' => 'fcm-token-abc']);
    }
}
