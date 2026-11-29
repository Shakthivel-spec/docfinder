<?php

namespace Tests\Feature\Web;

use App\Models\SocialIdentity;
use App\Models\User;
use App\Services\MfaService;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Google / Microsoft sign-in for the admin, doctor and patient web sign-ins and for the mobile app (one-time code + token
 * endpoints). ID tokens are REAL RS256 JWTs signed with a test key whose public half is served as the provider's key set, so the
 * signature, issuer, audience, nonce and expiry checks are exercised for real.
 */
class SocialLoginTest extends TestCase
{
    use RefreshDatabase;

    private const TENANT = '11111111-2222-3333-4444-555555555555';

    private $key;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.google.client_id' => 'g-client', 'services.google.client_secret' => 'g-secret',
            'services.microsoft.client_id' => 'm-client', 'services.microsoft.client_secret' => 'm-secret', 'services.microsoft.tenant' => self::TENANT,
        ]);
        $this->key = $this->newKey();
        Cache::flush();
    }

    /** A fresh RSA key. Windows PHP needs to be told where openssl.cnf is; elsewhere the default works. */
    private function newKey()
    {
        $opts = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (! getenv('OPENSSL_CONF') && is_file($cnf)) {
            $opts['config'] = $cnf;
        }

        return openssl_pkey_new($opts);
    }

    // --- helpers -------------------------------------------------------------------------------------------------

    private function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private function jwt(array $claims, ?string $alg = 'RS256', $key = null): string
    {
        $h = $this->b64(json_encode(['alg' => $alg, 'kid' => 'k1', 'typ' => 'JWT']));
        $p = $this->b64(json_encode($claims + ['exp' => time() + 600, 'iat' => time()]));
        openssl_sign("$h.$p", $sig, $key ?? $this->key, OPENSSL_ALGO_SHA256);

        return "$h.$p.".$this->b64($sig);
    }

    private function googleToken(string $email, array $over = []): string
    {
        return $this->jwt($over + ['iss' => 'https://accounts.google.com', 'aud' => 'g-client', 'sub' => 'g-'.md5($email), 'email' => $email, 'email_verified' => true, 'name' => 'Gina Google']);
    }

    private function msToken(string $email, array $over = []): string
    {
        $tid = $over['tid'] ?? self::TENANT;

        return $this->jwt($over + ['iss' => "https://login.microsoftonline.com/{$tid}/v2.0", 'aud' => 'm-client', 'tid' => $tid, 'sub' => 'm-'.md5($email), 'email' => $email, 'name' => 'Mia Micro']);
    }

    /** Serves the test public key as both providers' key sets and answers the token endpoints with $idToken. */
    private function fakeProviders(string $idToken): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory); // stubs cannot be replaced once set
        $d = openssl_pkey_get_details($this->key);
        Http::fake([
            'www.googleapis.com/oauth2/v1/certs' => Http::response(['k1' => $d['key']]),
            'login.microsoftonline.com/common/discovery/*' => Http::response(['keys' => [['kid' => 'k1', 'kty' => 'RSA', 'n' => $this->b64($d['rsa']['n']), 'e' => $this->b64($d['rsa']['e'])]]]),
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'x', 'id_token' => $idToken]),
            'login.microsoftonline.com/*/oauth2/v2.0/token' => Http::response(['access_token' => 'x', 'id_token' => $idToken]),
        ]);
    }

    /** @return array{state: string, nonce: string} */
    private function begin(string $provider, string $portal = 'admin', array $extra = []): array
    {
        $location = $this->get("/auth/{$provider}/redirect?".http_build_query(['portal' => $portal] + $extra))->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);

        return ['state' => $q['state'], 'nonce' => $q['nonce']];
    }

    /** Runs a whole web callback for $portal with the given kind of token. */
    private function signInVia(string $provider, string $portal, string $email, array $claimsOver = [], array $extra = [])
    {
        Cache::flush();
        $flow = $this->begin($provider, $portal, $extra);
        $over = ['nonce' => $flow['nonce']] + $claimsOver;
        $this->fakeProviders($provider === 'google' ? $this->googleToken($email, $over) : $this->msToken($email, $over));

        return $this->get("/auth/{$provider}/callback?code=abc&state=".$flow['state']);
    }

    // --- pages & redirect ----------------------------------------------------------------------------------------

    public function test_all_three_login_pages_offer_both_providers_for_their_own_portal(): void
    {
        foreach (['admin', 'doctor', 'patient'] as $portal) {
            $this->get("/{$portal}/login")->assertOk()->assertSee('Google')->assertSee('Microsoft')
                ->assertSee('portal='.$portal, false);
        }
    }

    public function test_the_redirect_goes_to_the_provider_with_our_callback_state_and_nonce(): void
    {
        $g = $this->get('/auth/google/redirect?portal=patient')->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $g);
        parse_str((string) parse_url($g, PHP_URL_QUERY), $q);
        $this->assertSame('g-client', $q['client_id']);
        $this->assertSame(route('auth.social.callback', 'google'), $q['redirect_uri']);
        $this->assertSame(40, strlen($q['state']));
        $this->assertNotEmpty($q['nonce']);

        $m = $this->get('/auth/microsoft/redirect?portal=doctor')->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://login.microsoftonline.com/'.self::TENANT.'/oauth2/v2.0/authorize?', $m);
        $this->assertStringNotContainsString('m-secret', $m, 'the client secret never goes through the browser');
    }

    public function test_an_unknown_provider_is_a_404_and_an_unconfigured_one_explains_itself(): void
    {
        $this->get('/auth/facebook/redirect')->assertNotFound();
        config(['services.google.client_id' => null]);
        $this->get('/auth/google/redirect?portal=patient')->assertRedirect('/patient/login')->assertSessionHas('error');
    }

    // --- web sign-in, per portal ---------------------------------------------------------------------------------

    public function test_an_admin_signs_in_with_google_and_it_is_audited(): void
    {
        $admin = $this->admin();
        $this->signInVia('google', 'admin', $admin->email)->assertRedirect('/admin');

        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login.google', 'actor_id' => $admin->id]);
        $this->assertDatabaseHas('social_identities', ['user_id' => $admin->id, 'provider' => 'google']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'oauth2.googleapis.com/token') && $r['client_secret'] === 'g-secret' && $r['code'] === 'abc');
    }

    public function test_a_doctor_signs_in_with_google_and_with_microsoft(): void
    {
        $doctor = $this->doctor();
        $doctor->forceFill(['must_change_password' => true])->save(); // a temporary password does not block a provider sign-in

        $this->signInVia('microsoft', 'doctor', $doctor->email)->assertRedirect('/doctor');
        $this->assertAuthenticatedAs($doctor);
        $this->post('/logout');

        $this->signInVia('google', 'doctor', strtoupper($doctor->email))->assertRedirect('/doctor');
        $this->assertAuthenticatedAs($doctor);
        $this->assertSame(1, User::where('email', $doctor->email)->count());
    }

    public function test_a_patient_signs_in_with_google_and_microsoft_and_a_new_patient_is_created_once(): void
    {
        $existing = $this->patient();
        $this->signInVia('google', 'patient', $existing->email)->assertRedirect('/patient');
        $this->assertAuthenticatedAs($existing);
        $this->assertNotNull($existing->fresh()->email_verified_at, 'the provider proved the mailbox');
        $this->post('/logout');

        $before = User::count();
        $this->signInVia('microsoft', 'patient', 'new.person@example.com')->assertRedirect('/patient');
        $new = User::where('email', 'new.person@example.com')->firstOrFail();
        $this->assertSame('patient', $new->role->value);
        $this->assertSame('active', $new->status->value);
        $this->assertNull($new->password);
        $this->assertSame($before + 1, User::count());
        $this->post('/logout');

        // Same person again (and with the other provider): the same account, no duplicate.
        $this->signInVia('google', 'patient', 'new.person@example.com')->assertRedirect('/patient');
        $this->assertSame($before + 1, User::count());
        $this->get('/patient')->assertOk();
    }

    public function test_the_portal_is_a_door_not_an_authority_roles_never_cross_and_never_change(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $admin = $this->admin();

        foreach ([[$patient, 'doctor'], [$patient, 'admin'], [$doctor, 'patient'], [$doctor, 'admin'], [$admin, 'patient'], [$admin, 'doctor']] as [$user, $portal]) {
            $this->signInVia('google', $portal, $user->email)->assertRedirect("/{$portal}/login")->assertSessionHas('error');
            $this->assertGuest();
            $this->assertSame($user->role->value, $user->fresh()->role->value, 'a role is never changed by signing in');
        }
    }

    public function test_doctors_and_admins_are_never_created_by_signing_in_and_inactive_accounts_are_refused(): void
    {
        $before = User::count();
        $this->signInVia('google', 'doctor', 'stranger@example.com')->assertRedirect('/doctor/login')->assertSessionHas('error');
        $this->signInVia('google', 'admin', 'stranger@example.com')->assertRedirect('/admin/login')->assertSessionHas('error');
        $this->assertSame($before, User::count());

        $inactive = $this->patient();
        $inactive->forceFill(['status' => 'inactive'])->save();
        $this->signInVia('google', 'patient', $inactive->email)->assertRedirect('/patient/login')->assertSessionHas('error');
        $this->assertGuest();

        $invited = $this->doctor();
        $invited->forceFill(['status' => 'invited'])->save();
        $this->signInVia('google', 'doctor', $invited->email)->assertRedirect('/doctor/login')->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_an_unverified_google_email_proves_nothing(): void
    {
        $patient = $this->patient();
        $this->signInVia('google', 'patient', $patient->email, ['email_verified' => false])->assertRedirect('/patient/login')->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_microsoft_accounts_from_another_tenant_and_multi_tenant_settings_are_refused(): void
    {
        $admin = $this->admin();
        $this->signInVia('microsoft', 'admin', $admin->email, ['tid' => '99999999-9999-9999-9999-999999999999', 'iss' => 'https://login.microsoftonline.com/99999999-9999-9999-9999-999999999999/v2.0'])
            ->assertRedirect('/admin/login')->assertSessionHas('error');
        $this->assertGuest();

        config(['services.microsoft.tenant' => 'common']);
        $this->signInVia('microsoft', 'admin', $admin->email)->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_a_forged_wrong_audience_wrong_nonce_or_expired_token_is_refused(): void
    {
        $admin = $this->admin();
        $other = $this->newKey();

        foreach ([
            ['sig', fn ($n) => $this->jwt(['iss' => 'https://accounts.google.com', 'aud' => 'g-client', 'sub' => 's', 'email' => $admin->email, 'email_verified' => true, 'nonce' => $n], 'RS256', $other)],
            ['aud', fn ($n) => $this->googleToken($admin->email, ['aud' => 'somebody-else', 'nonce' => $n])],
            ['nonce', fn ($n) => $this->googleToken($admin->email, ['nonce' => 'not-the-nonce'])],
            ['exp', fn ($n) => $this->googleToken($admin->email, ['nonce' => $n, 'exp' => time() - 3600])],
            ['iss', fn ($n) => $this->googleToken($admin->email, ['nonce' => $n, 'iss' => 'https://evil.example'])],
            ['alg', fn ($n) => $this->jwt(['iss' => 'https://accounts.google.com', 'aud' => 'g-client', 'sub' => 's', 'email' => $admin->email, 'email_verified' => true, 'nonce' => $n], 'none')],
        ] as [$why, $make]) {
            Cache::flush();
            $flow = $this->begin('google', 'admin');
            $this->fakeProviders($make($flow['nonce']));
            $this->get('/auth/google/callback?code=abc&state='.$flow['state'])->assertRedirect('/admin/login')->assertSessionHas('error');
            $this->assertGuest();
        }
    }

    public function test_a_wrong_missing_or_reused_state_is_refused_and_provider_errors_are_friendly(): void
    {
        $admin = $this->admin();
        $flow = $this->begin('google', 'admin');
        $this->fakeProviders($this->googleToken($admin->email, ['nonce' => $flow['nonce']]));

        $this->get('/auth/google/callback?code=abc&state=wrong')->assertRedirect('/admin/login')->assertSessionHas('error');
        $this->get('/auth/google/callback?code=abc&state='.$flow['state'])->assertRedirect('/admin/login'); // consumed by the failed attempt
        $this->get('/auth/google/callback?code=abc')->assertRedirect('/admin/login');
        $this->assertGuest();

        $this->get('/auth/google/callback?error=access_denied&state=x')->assertRedirect('/admin/login')->assertSessionHas('error');

        Cache::flush();
        $f2 = $this->begin('google', 'patient');
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400)]);
        $this->get('/auth/google/callback?code=bad&state='.$f2['state'])->assertRedirect('/patient/login')
            ->assertSessionHas('error', 'We could not complete that sign-in. Please try again or use your email and password.');
    }

    public function test_two_step_verification_still_applies_after_a_social_sign_in(): void
    {
        $admin = $this->admin();
        $mfa = app(MfaService::class);
        $secret = $mfa->begin($admin);
        $mfa->confirm($admin->fresh(), app(TotpService::class)->code($secret, app(TotpService::class)->currentStep()));

        $this->signInVia('google', 'admin', $admin->email)->assertRedirect('/admin/login/verify');
        $this->assertGuest();
        $this->post('/admin/login/verify', ['code' => app(TotpService::class)->code($secret, app(TotpService::class)->currentStep() + 1)])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_linked_identity_survives_an_email_change_at_the_provider(): void
    {
        $patient = $this->patient();
        $this->signInVia('google', 'patient', $patient->email)->assertRedirect('/patient');
        $sub = SocialIdentity::where('user_id', $patient->id)->value('provider_user_id');
        $this->post('/logout');

        // Same Google account (same subject), new address on it: still the same Doctor Around account, not a new one.
        $before = User::count();
        $this->signInVia('google', 'patient', 'renamed@example.com', ['sub' => $sub])->assertRedirect('/patient');
        $this->assertAuthenticatedAs($patient);
        $this->assertSame($before, User::count());
    }

    // --- mobile: one-time code hand-off -------------------------------------------------------------------------------

    private function pkce(): array
    {
        $verifier = $this->b64(random_bytes(32));

        return [$verifier, $this->b64(hash('sha256', $verifier, true))];
    }

    public function test_the_app_flow_hands_back_a_one_time_code_that_swaps_for_a_token_once(): void
    {
        $patient = $this->patient();
        [$verifier, $challenge] = $this->pkce();

        $res = $this->signInVia('google', 'patient', $patient->email, [], ['client' => 'app', 'challenge' => $challenge, 'app_state' => 'abc123']);
        $location = $res->headers->get('Location');
        $this->assertStringStartsWith('doctorapp://auth/callback?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);
        $this->assertSame('abc123', $q['state']);
        $this->assertGuest();

        // The wrong verifier (another app that caught the deep link) gets nothing.
        $this->postJson('/api/v1/auth/social/exchange', ['code' => $q['code'], 'verifier' => $this->b64(random_bytes(32))])->assertStatus(401);

        $ok = $this->postJson('/api/v1/auth/social/exchange', ['code' => $q['code'], 'verifier' => $verifier, 'device_name' => 'pixel'])->assertOk();
        $this->assertNotEmpty($ok->json('token'));
        $this->assertSame('patient', $ok->json('user.role'));

        // Single use.
        $this->postJson('/api/v1/auth/social/exchange', ['code' => $q['code'], 'verifier' => $verifier])->assertStatus(401);
    }

    public function test_the_app_flow_works_for_doctors_refuses_admins_and_reports_errors_on_the_deep_link(): void
    {
        $doctor = $this->doctor();
        [$verifier, $challenge] = $this->pkce();
        $loc = $this->signInVia('microsoft', 'doctor', $doctor->email, [], ['client' => 'app', 'challenge' => $challenge, 'app_state' => 's'])->headers->get('Location');
        parse_str((string) parse_url($loc, PHP_URL_QUERY), $q);
        $this->postJson('/api/v1/auth/social/exchange', ['code' => $q['code'], 'verifier' => $verifier])->assertOk()->assertJsonPath('user.role', 'doctor');

        // Admin is not an app sign-in via the provider.
        $this->get('/auth/google/redirect?portal=admin&client=app&challenge='.$challenge)->assertRedirectContains('doctorapp://auth/callback?error=');

        // A patient email on the doctor door: the error comes back on the deep link, no code.
        $patient = $this->patient();
        $loc = $this->signInVia('google', 'doctor', $patient->email, [], ['client' => 'app', 'challenge' => $challenge, 'app_state' => 's'])->headers->get('Location');
        $this->assertStringContainsString('error=', $loc);
        $this->assertStringNotContainsString('code=', $loc);
    }

    public function test_the_app_flow_asks_for_the_authenticator_code_on_accounts_with_two_step_verification(): void
    {
        $doctor = $this->doctor();
        $mfa = app(MfaService::class);
        $secret = $mfa->begin($doctor);
        $mfa->confirm($doctor->fresh(), app(TotpService::class)->code($secret, app(TotpService::class)->currentStep()));
        [$verifier, $challenge] = $this->pkce();
        $loc = $this->signInVia('google', 'doctor', $doctor->email, [], ['client' => 'app', 'challenge' => $challenge, 'app_state' => 's'])->headers->get('Location');
        parse_str((string) parse_url($loc, PHP_URL_QUERY), $q);

        $this->postJson('/api/v1/auth/social/exchange', ['code' => $q['code'], 'verifier' => $verifier])->assertStatus(422)->assertJsonPath('error.code', 'mfa_required');
        $this->postJson('/api/v1/auth/social/exchange', ['code' => $q['code'], 'verifier' => $verifier, 'otp' => '000000'])->assertStatus(422);
        $this->postJson('/api/v1/auth/social/exchange', ['code' => $q['code'], 'verifier' => $verifier, 'otp' => app(TotpService::class)->code($secret, app(TotpService::class)->currentStep() + 1)])->assertOk();
    }

    // --- mobile: ID token verified by the API ------------------------------------------------------------------------

    public function test_the_api_verifies_a_google_or_microsoft_id_token_itself(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->fakeProviders('unused');

        $this->postJson('/api/v1/auth/social/token', ['provider' => 'google', 'id_token' => $this->googleToken($patient->email), 'role' => 'patient'])
            ->assertOk()->assertJsonPath('user.role', 'patient')->assertJsonStructure(['token']);
        $this->postJson('/api/v1/auth/social/token', ['provider' => 'microsoft', 'id_token' => $this->msToken($doctor->email), 'role' => 'doctor'])
            ->assertOk()->assertJsonPath('user.role', 'doctor');

        // A new patient is created (once); a new doctor never is.
        $this->postJson('/api/v1/auth/social/token', ['provider' => 'google', 'id_token' => $this->googleToken('fresh@example.com'), 'role' => 'patient'])->assertOk();
        $this->postJson('/api/v1/auth/social/token', ['provider' => 'google', 'id_token' => $this->googleToken('fresh2@example.com'), 'role' => 'doctor'])->assertStatus(403)->assertJsonPath('error.code', 'not_registered');
        $this->assertSame(1, User::where('email', 'fresh@example.com')->count());
        $this->assertSame(0, User::where('email', 'fresh2@example.com')->count());

        // Wrong door, bad audience, forged signature, admin role: all refused.
        $this->postJson('/api/v1/auth/social/token', ['provider' => 'google', 'id_token' => $this->googleToken($patient->email), 'role' => 'doctor'])->assertStatus(403)->assertJsonPath('error.code', 'wrong_portal');
        $this->postJson('/api/v1/auth/social/token', ['provider' => 'google', 'id_token' => $this->googleToken($patient->email, ['aud' => 'x']), 'role' => 'patient'])->assertStatus(401);
        $forged = $this->jwt(['iss' => 'https://accounts.google.com', 'aud' => 'g-client', 'sub' => 's', 'email' => $patient->email, 'email_verified' => true], 'RS256', $this->newKey());
        $this->postJson('/api/v1/auth/social/token', ['provider' => 'google', 'id_token' => $forged, 'role' => 'patient'])->assertStatus(401);
        $this->postJson('/api/v1/auth/social/token', ['provider' => 'google', 'id_token' => $this->googleToken($patient->email), 'role' => 'admin'])->assertStatus(422);
    }
}
