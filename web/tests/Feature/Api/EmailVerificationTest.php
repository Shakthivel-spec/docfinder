<?php

namespace Tests\Feature\Api;

use App\Enums\ConsultationMode;
use App\Mail\VerificationCodeMail;
use App\Models\User;
use App\Services\BookingService;
use App\Services\EmailCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function lastCode(): string
    {
        $sent = Mail::sent(VerificationCodeMail::class);

        return $sent->last()->code;
    }

    private function register(string $email = 'new@example.com')
    {
        return $this->postJson('/api/v1/auth/register', [
            'name' => 'New Patient', 'email' => $email, 'password' => 'Password-123', 'password_confirmation' => 'Password-123',
            'accept_terms' => true, 'device_name' => 'test',
        ]);
    }

    public function test_registering_sends_a_code_and_the_account_starts_unverified(): void
    {
        Mail::fake();

        $res = $this->register()->assertCreated();

        $res->assertJsonPath('user.email_verified', false);
        Mail::assertSent(VerificationCodeMail::class, fn ($m) => $m->hasTo('new@example.com') && preg_match('/^\d{6}$/', $m->code));
        $this->assertNull(User::where('email', 'new@example.com')->value('email_verified_at'));
    }

    public function test_an_unverified_patient_cannot_book_until_the_code_is_entered(): void
    {
        Mail::fake();
        $token = $this->register()->json('token');
        $doctor = $this->doctor();
        $body = ['doctor_id' => $doctor->id, 'starts_at' => $this->slot(3, '10:00')->toIso8601String(), 'mode' => 'video'];

        $this->withToken($token)->postJson('/api/v1/appointments', $body)->assertStatus(403)->assertJsonPath('error.code', 'email_unverified');

        $this->postJson('/api/v1/auth/verify-email', ['code' => '000000'])->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/v1/auth/verify-email', ['code' => $this->lastCode()])->assertOk()->assertJsonPath('user.email_verified', true);

        $this->withToken($token)->postJson('/api/v1/appointments', $body)->assertCreated();
    }

    public function test_a_wrong_code_five_times_burns_the_code(): void
    {
        Mail::fake();
        $token = $this->register()->json('token');
        $code = $this->lastCode();

        foreach (range(1, 5) as $i) {
            $this->withToken($token)->postJson('/api/v1/auth/verify-email', ['code' => $code === '123456' ? '654321' : '123456'])->assertUnprocessable();
            $this->app['auth']->forgetGuards();
        }
        $this->withToken($token)->postJson('/api/v1/auth/verify-email', ['code' => $code])->assertUnprocessable();
    }

    public function test_a_code_expires_and_a_used_code_cannot_be_reused(): void
    {
        Mail::fake();
        $codes = app(EmailCodeService::class);
        $codes->send('a@example.com', 'account');
        $code = $this->lastCode();

        $this->assertTrue($codes->verify('a@example.com', 'account', $code));
        $this->assertFalse($codes->verify('a@example.com', 'account', $code), 'single use');

        $codes->send('a@example.com', 'account');
        $fresh = $this->lastCode();
        $this->travel(11)->minutes();
        $this->assertFalse($codes->verify('a@example.com', 'account', $fresh), 'expired after 10 minutes');
    }

    public function test_a_code_for_one_purpose_or_address_does_not_work_for_another(): void
    {
        Mail::fake();
        $codes = app(EmailCodeService::class);
        $codes->send('a@example.com', 'account');
        $code = $this->lastCode();

        $this->assertFalse($codes->verify('a@example.com', 'booking', $code));
        $this->assertFalse($codes->verify('b@example.com', 'account', $code));
        $this->assertTrue($codes->verify('A@Example.com', 'account', $code), 'addresses are case-insensitive');
    }

    public function test_requesting_codes_is_rate_limited_per_address(): void
    {
        Mail::fake();
        $codes = app(EmailCodeService::class);

        foreach (range(1, 5) as $i) {
            $codes->send('spam@example.com', 'account');
        }
        $this->expectException(\App\Exceptions\BookingRuleException::class);
        $codes->send('spam@example.com', 'account');
    }

    public function test_resend_sends_a_new_code_and_a_verified_user_is_left_alone(): void
    {
        Mail::fake();
        $token = $this->register()->json('token');

        $this->withToken($token)->postJson('/api/v1/auth/resend-verification')->assertOk();
        Mail::assertSent(VerificationCodeMail::class, 2);

        $verified = $this->patient();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($verified);
        $this->postJson('/api/v1/auth/resend-verification')->assertOk();
        Mail::assertSent(VerificationCodeMail::class, 2);
    }

    public function test_the_service_level_rule_also_protects_other_booking_paths(): void
    {
        $patient = $this->patient();
        $patient->forceFill(['email_verified_at' => null])->save();

        $this->expectException(\App\Exceptions\BookingRuleException::class);
        app(BookingService::class)->book($patient, $this->doctor(), $this->slot(3, '10:00'), ConsultationMode::Video);
    }
}
