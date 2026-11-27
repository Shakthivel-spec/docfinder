<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Auth\SocialLoginController;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\MfaService;
use App\Services\Social\SocialIdentityVerifier;
use App\Services\Social\SocialSignInException;
use App\Services\Social\SocialSignInService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Google / Microsoft sign-in for the mobile app. Two ways in, one account policy (SocialSignInService):
 *
 *  - POST /auth/social/exchange: the app finished the browser flow started at /auth/{provider}/redirect?client=app and holds a
 *    one-time code (see SocialLoginController). The code is single-use, expires after two minutes and is bound to the app's
 *    PKCE verifier. This is the path the app uses: the provider's client secret never leaves the server.
 *  - POST /auth/social/token: the app (or a native sign-in SDK) already holds an ID token from Google or Microsoft. The
 *    signature, issuer, audience and expiry are verified HERE against the provider's published keys; nothing the app says
 *    about who the person is is trusted.
 *
 * Both return the same token response as the password login, and both honour two-step verification.
 */
class SocialAuthController extends Controller
{
    private const MAX_CODE_ATTEMPTS = 5;

    public function __construct(
        private readonly SocialIdentityVerifier $verifier,
        private readonly SocialSignInService $accounts,
        private readonly MfaService $mfa,
    ) {}

    public function token(Request $request): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(SocialIdentityVerifier::PROVIDERS))],
            'id_token' => ['required', 'string', 'max:6000'],
            'role' => ['required', Rule::in(['patient', 'doctor'])],
            'device_name' => ['nullable', 'string', 'max:100'],
            'otp' => ['nullable', 'string', 'max:32'],
        ]);

        try {
            $identity = $this->verifier->fromIdToken($data['provider'], $data['id_token']);
            $user = $this->accounts->resolve($identity, Role::from($data['role']))['user'];
        } catch (SocialSignInException $e) {
            return $this->refused($e);
        }

        return $this->issue($user, $data['device_name'] ?? null, $data['otp'] ?? null);
    }

    public function exchange(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'verifier' => ['required', 'string', 'min:43', 'max:128'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'otp' => ['nullable', 'string', 'max:32'],
        ]);

        $key = SocialLoginController::handoffKey($data['code']);
        $handoff = Cache::get($key);
        if (! is_array($handoff)) {
            return $this->expired();
        }

        // PKCE: only the app that started the sign-in knows the verifier. A wrong one burns an attempt (and the code, after a few).
        $expected = rtrim(strtr(base64_encode(hash('sha256', $data['verifier'], true)), '+/', '-_'), '=');
        if (! hash_equals((string) $handoff['challenge'], $expected)) {
            $handoff['attempts']++;
            $handoff['attempts'] >= self::MAX_CODE_ATTEMPTS ? Cache::forget($key) : Cache::put($key, $handoff, now()->addSeconds(SocialLoginController::HANDOFF_TTL));

            return $this->expired();
        }

        $user = User::query()->find($handoff['user_id']);
        if (! $user || ! $user->status->canSignIn() || $user->role->value !== $handoff['portal']) {
            Cache::forget($key);

            return $this->expired();
        }

        // Two-step verification: the code stays valid while the app asks for the authenticator code.
        $response = $this->issue($user, $data['device_name'] ?? null, $data['otp'] ?? null);
        if ($response->getStatusCode() < 300) {
            Cache::forget($key);
        }

        return $response;
    }

    // ---------------------------------------------------------------------------------------------------------------

    private function issue(User $user, ?string $deviceName, ?string $otp): JsonResponse
    {
        if ($this->mfa->mustEnrol($user)) {
            return response()->json(['message' => 'Two-step verification must be set up on the web console before you can sign in here.', 'error' => ['code' => 'mfa_setup_required']], 403);
        }
        if ($user->hasMfa()) {
            if ($otp === null || $otp === '') {
                return response()->json(['message' => 'Enter the 6-digit code from your authenticator app.', 'error' => ['code' => 'mfa_required']], 422);
            }
            if (! $this->mfa->verify($user, $otp)) {
                throw ValidationException::withMessages(['otp' => ['That code is not right. Please try again.']]);
            }
        }

        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        $user->load(['customerProfile', 'doctorProfile.specialty', 'doctorProfile.user', 'permissions']);
        $token = $user->createToken($deviceName ?: 'mobile', ['*'], now()->addMinutes((int) config('sanctum.expiration') ?: 10080));

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => new UserResource($user),
        ]);
    }

    private function refused(SocialSignInException $e): JsonResponse
    {
        $status = match ($e->errorCode) {
            'not_configured' => 503,
            'invalid_token', 'email_unverified', 'wrong_tenant', 'no_email', 'provider_error' => 401,
            default => 403, // wrong portal, not registered, inactive...
        };

        return response()->json(['message' => $e->getMessage(), 'error' => ['code' => $e->errorCode]], $status);
    }

    private function expired(): JsonResponse
    {
        return response()->json(['message' => 'That sign-in link has expired. Please try again.', 'error' => ['code' => 'invalid_code']], 401);
    }
}
