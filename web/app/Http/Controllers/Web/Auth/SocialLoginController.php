<?php

namespace App\Http\Controllers\Web\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Services\Social\SocialIdentityVerifier;
use App\Services\Social\SocialSignInException;
use App\Services\Social\SocialSignInService;
use App\Services\StaffSignIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Continue with Google / Microsoft" for the three web sign-ins (admin, doctor, patient) AND for the mobile app.
 *
 * Web:    /auth/{provider}/redirect?portal=admin|doctor|patient  ->  provider  ->  /auth/{provider}/callback  ->  that portal's home.
 * Mobile: the app opens /auth/{provider}/redirect?portal=patient|doctor&client=app&challenge=...&app_state=... in a system browser
 *         tab; the callback hands the app a short-lived ONE-TIME code on its deep link (doctorapp://auth/callback), and the app
 *         swaps that for its API token with POST /api/v1/auth/social/exchange (SocialAuthController). The client secret therefore
 *         never leaves the server, the same registered redirect URL serves web and app, and the one-time code is bound (PKCE) to
 *         the app that started the flow, so another app that catches the deep link cannot use it.
 *
 * Which account is signed in, and which are refused, is decided by SocialSignInService (never a role change, never a duplicate).
 * Two-step verification (if the account has it) still follows a staff sign-in.
 */
class SocialLoginController extends Controller
{
    /** One-time app hand-off codes live this long (seconds). */
    public const HANDOFF_TTL = 120;

    public function __construct(
        private readonly SocialIdentityVerifier $verifier,
        private readonly SocialSignInService $accounts,
        private readonly StaffSignIn $signIn,
    ) {}

    public function redirect(Request $request, string $provider): RedirectResponse
    {
        $portal = Role::tryFrom((string) $request->query('portal', 'admin')) ?? Role::Admin;
        $mobile = $request->query('client') === 'app';
        $challenge = (string) $request->query('challenge', '');
        $appState = (string) $request->query('app_state', '');

        if ($mobile && ($portal === Role::Admin || ! preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge) || ! preg_match('/^[A-Za-z0-9_-]{0,64}$/', $appState))) {
            return $this->fail($portal, true, $appState, 'That sign-in request is not valid. Please try again from the app.');
        }
        if (! $this->verifier->configured($provider)) {
            return $this->fail($portal, $mobile, $appState, 'That sign-in option is not available right now. Please use your email and password.');
        }

        $state = Str::random(40);
        $nonce = Str::random(32);
        $request->session()->put("oauth.{$provider}", ['state' => $state, 'nonce' => $nonce, 'portal' => $portal->value, 'mobile' => $mobile, 'challenge' => $challenge, 'appState' => $appState]);

        return redirect()->away($this->verifier->authorizeUrl($provider, route('auth.social.callback', $provider), $state, $nonce));
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        /** @var array{state: string, nonce: string, portal: string, mobile: bool, challenge: string, appState: string}|null $ctx */
        $ctx = $request->session()->pull("oauth.{$provider}");
        $portal = Role::tryFrom((string) ($ctx['portal'] ?? '')) ?? Role::Admin;
        $mobile = (bool) ($ctx['mobile'] ?? false);
        $appState = (string) ($ctx['appState'] ?? '');

        if (! $ctx || ! $this->verifier->configured($provider)) {
            return $this->fail($portal, $mobile, $appState, 'That sign-in link has expired. Please try again.');
        }
        if ($request->query('error')) {
            return $this->fail($portal, $mobile, $appState, 'Sign-in was cancelled. You can try again or use your email and password.');
        }
        if (! hash_equals($ctx['state'], (string) $request->query('state', '')) || ! $request->filled('code')) {
            return $this->fail($portal, $mobile, $appState, 'That sign-in link has expired. Please try again.');
        }

        try {
            $identity = $this->verifier->fromAuthorizationCode($provider, (string) $request->query('code'), route('auth.social.callback', $provider), $ctx['nonce']);
            $user = $this->accounts->resolve($identity, $portal)['user'];
        } catch (SocialSignInException $e) {
            if ($e->getPrevious()) {
                Log::warning('Social sign-in failed', ['provider' => $provider, 'code' => $e->errorCode, 'error' => Str::limit($e->getPrevious()->getMessage(), 200)]);
            }

            return $this->fail($portal, $mobile, $appState, $e->getMessage());
        } catch (Throwable $e) {
            Log::warning('Social sign-in failed', ['provider' => $provider, 'error' => Str::limit($e->getMessage(), 200)]);

            return $this->fail($portal, $mobile, $appState, 'We could not complete that sign-in. Please try again or use your email and password.');
        }

        if ($mobile) {
            $code = Str::random(48);
            Cache::put(self::handoffKey($code), ['user_id' => $user->id, 'challenge' => $ctx['challenge'], 'portal' => $portal->value, 'attempts' => 0], now()->addSeconds(self::HANDOFF_TTL));

            return redirect()->away($this->deepLink(['code' => $code, 'state' => $appState]));
        }

        return $this->signIn->complete($request, $user, false, true);
    }

    // ---------------------------------------------------------------------------------------------------------------

    public static function handoffKey(string $code): string
    {
        return 'social:handoff:'.hash('sha256', $code);
    }

    /** @param  array<string, string>  $params */
    private function deepLink(array $params): string
    {
        return config('doctorapp.app_scheme', 'doctorapp').'://auth/callback?'.http_build_query($params);
    }

    private function fail(Role $portal, bool $mobile, string $appState, string $message): RedirectResponse
    {
        if ($mobile) {
            return redirect()->away($this->deepLink(['error' => $message, 'state' => $appState]));
        }

        return redirect()->route(match ($portal) {
            Role::Doctor => 'doctor.login',
            Role::Patient => 'patient.login',
            default => 'admin.login',
        })->with('error', $message);
    }
}
