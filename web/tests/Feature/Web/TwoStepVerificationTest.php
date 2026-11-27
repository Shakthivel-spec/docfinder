<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Services\MfaService;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TwoStepVerificationTest extends TestCase
{
    use RefreshDatabase;

    private TotpService $totp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->totp = app(TotpService::class);
    }

    /** A code the server will accept now. $ahead = steps into the future (the server allows one, which also lets a test use a fresh step). */
    private function code(User $user, int $ahead = 0): string
    {
        return $this->totp->code($user->fresh()->mfa_secret, $this->totp->currentStep() + $ahead);
    }

    /** @return list<string> recovery codes */
    private function enable(User $user): array
    {
        $mfa = app(MfaService::class);
        $mfa->begin($user);

        $codes = $mfa->confirm($user->fresh(), $this->code($user));
        $user->refresh(); // the instance a test passes to actingAs() must see the change, as a real request's user would

        return $codes;
    }

    public function test_totp_matches_the_rfc_6238_test_vector(): void
    {
        // RFC 6238 appendix B: secret "12345678901234567890", T=59 s -> 94287082 (the last six digits are 287082).
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('287082', $this->totp->code($secret, intdiv(59, 30)));
        $this->assertSame(intdiv(59, 30), $this->totp->verify($secret, '287082', 59));
        $this->assertNull($this->totp->verify($secret, '000000', 59));
        $this->assertNull($this->totp->verify($secret, '12345', 59));
        $this->assertNull($this->totp->verify($secret, 'abcdef', 59));
    }

    public function test_enrolment_needs_a_correct_code_and_stores_nothing_in_plain_text(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->get('/account/security')->assertOk()->assertSee('Set up two-step verification');
        $this->post('/account/security/begin')->assertRedirect('/account/security');
        $secret = $admin->fresh()->mfa_secret;
        $this->get('/account/security')->assertOk()->assertSee(trim(chunk_split($secret, 4, ' ')));

        $this->post('/account/security/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($admin->fresh()->hasMfa());

        $this->post('/account/security/confirm', ['code' => $this->code($admin)])->assertRedirect('/account/security');
        $this->assertTrue($admin->fresh()->hasMfa());
        $this->get('/account/security')->assertOk()->assertSee('Save your recovery codes')->assertSee('data-recovery-codes', false);
        // The recovery codes are shown once.
        $this->get('/account/security')->assertDontSee('Save your recovery codes');

        $raw = DB::table('users')->where('id', $admin->id)->first();
        $this->assertStringNotContainsString($secret, $raw->mfa_secret, 'secret must be encrypted at rest');
        $this->assertCount(10, $admin->fresh()->mfa_recovery_codes);
        $this->assertStringNotContainsString('-', $raw->mfa_recovery_codes);
    }

    public function test_password_alone_does_not_sign_in_an_account_with_two_step_verification(): void
    {
        $admin = $this->admin();
        $this->enable($admin);

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/admin/login/verify');
        $this->assertGuest();
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login/verify')->assertOk()->assertSee('Two-step verification');

        $this->post('/admin/login/verify', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/admin/login/verify', ['code' => $this->code($admin, 1)])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_the_challenge_is_unreachable_without_a_password_step_and_an_used_code_cannot_be_replayed(): void
    {
        $this->get('/admin/login/verify')->assertRedirect('/admin/login');
        $this->post('/admin/login/verify', ['code' => '123456'])->assertRedirect('/admin/login');

        $admin = $this->admin();
        $this->enable($admin);
        $code = $this->code($admin, 1);

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password']);
        $this->post('/admin/login/verify', ['code' => $code])->assertRedirect('/admin');

        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password']);
        $this->post('/admin/login/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_five_wrong_codes_send_the_user_back_to_the_password_step(): void
    {
        $admin = $this->admin();
        $this->enable($admin);
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password']);

        foreach (range(1, 4) as $_) {
            $this->post('/admin/login/verify', ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post('/admin/login/verify', ['code' => '000000'])->assertRedirect('/admin/login');
        // The parked sign-in is gone: the right code would need a new password step first.
        $this->assertNull(session('mfa.user_id'));
        $this->assertGuest();
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        $admin = $this->admin();
        $codes = $this->enable($admin);

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password']);
        $this->post('/admin/login/verify', ['code' => $codes[0]])->assertRedirect('/admin');
        $this->assertCount(9, $admin->fresh()->mfa_recovery_codes);

        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password']);
        $this->post('/admin/login/verify', ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->post('/admin/login/verify', ['code' => $codes[1]])->assertRedirect('/admin');
    }

    public function test_doctors_can_use_it_too(): void
    {
        $doctor = $this->doctor();
        $this->enable($doctor);

        $this->post('/doctor/login', ['email' => $doctor->email, 'password' => 'password'])->assertRedirect('/admin/login/verify');
        $this->post('/admin/login/verify', ['code' => $this->code($doctor, 1)])->assertRedirect('/doctor');
    }

    public function test_changing_or_turning_off_needs_the_password_and_a_current_code(): void
    {
        $admin = $this->admin();
        $this->enable($admin);
        $this->actingAs($admin);

        $this->delete('/account/security', ['password' => 'wrong', 'code' => $this->code($admin, 1)])->assertSessionHasErrors('password');
        $this->delete('/account/security', ['password' => 'password', 'code' => '000000'])->assertSessionHasErrors('code');
        $this->assertTrue($admin->fresh()->hasMfa());

        $old = $admin->fresh()->mfa_recovery_codes;
        $this->post('/account/security/recovery', ['password' => 'password', 'code' => $this->code($admin, 1)])->assertRedirect('/account/security');
        $this->assertNotSame($old, $admin->fresh()->mfa_recovery_codes);

        // The step above is spent: wait for the next one (the server accepts one step of drift).
        $this->delete('/account/security', ['password' => 'password', 'code' => $this->code($admin, 1)])->assertSessionHasErrors('code');
        $codes = app(MfaService::class)->regenerateRecoveryCodes($admin->fresh());
        $admin->refresh();
        $this->delete('/account/security', ['password' => 'password', 'code' => $codes[0]])->assertRedirect('/account/security');
        $this->assertFalse($admin->fresh()->hasMfa());
        $this->assertNull($admin->fresh()->mfa_secret);
    }

    public function test_enforcement_sends_super_admins_to_set_it_up_but_not_hospital_admins(): void
    {
        config(['doctorapp.mfa.enforce_super_admins' => true]);
        $super = $this->admin();

        $this->actingAs($super)->get('/admin')->assertRedirect('/account/security');
        $this->get('/admin/doctors')->assertRedirect('/account/security');
        $this->get('/account/security')->assertOk()->assertSee('required for your account');

        $this->enable($super);
        $this->get('/admin')->assertOk();
        $this->delete('/account/security', ['password' => 'password', 'code' => '000000'])->assertForbidden();
    }

    public function test_api_login_requires_the_code_for_accounts_with_it(): void
    {
        $admin = $this->admin();
        $this->enable($admin);
        $body = ['email' => $admin->email, 'password' => 'password', 'role' => 'admin', 'device_name' => 'test'];

        $this->postJson('/api/v1/auth/login', $body)->assertStatus(422)->assertJsonPath('error.code', 'mfa_required');
        $this->postJson('/api/v1/auth/login', $body + ['otp' => '000000'])->assertStatus(422)->assertJsonValidationErrors('otp');
        $this->postJson('/api/v1/auth/login', $body + ['otp' => $this->code($admin, 1)])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_api_login_is_unchanged_without_it_and_refuses_unenrolled_super_admins_when_enforced(): void
    {
        $admin = $this->admin();
        $body = ['email' => $admin->email, 'password' => 'password', 'role' => 'admin', 'device_name' => 'test'];
        $this->postJson('/api/v1/auth/login', $body)->assertOk();

        config(['doctorapp.mfa.enforce_super_admins' => true]);
        $this->postJson('/api/v1/auth/login', $body)->assertStatus(403)->assertJsonPath('error.code', 'mfa_setup_required');
    }

    public function test_the_secret_is_never_serialised(): void
    {
        $admin = $this->admin();
        $this->enable($admin);

        $this->assertArrayNotHasKey('mfa_secret', $admin->fresh()->toArray());
        $this->assertArrayNotHasKey('mfa_recovery_codes', $admin->fresh()->toArray());
    }
}
