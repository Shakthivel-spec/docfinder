<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\DeviceTokenRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\PatientAccountService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly PatientAccountService $patients) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->patients->register($request->validated());
        app(\App\Services\AccountMailService::class)->welcome($user);
        // Booking needs a verified address: send the code now (a failure to send must not block sign-up).
        try {
            app(\App\Services\EmailCodeService::class)->send($user->email, 'account', $user->name);
        } catch (\Throwable $e) {
            report($e);
        }

        return $this->tokenResponse($user, $request->input('device_name'), 201);
    }

    public function login(LoginRequest $request, \App\Services\MfaService $mfa): JsonResponse
    {
        $user = User::where('email', strtolower($request->input('email')))->first();

        // Same message for unknown email and wrong password: no account enumeration.
        if (! User::passwordMatches($user, (string) $request->input('password'))) {
            throw ValidationException::withMessages(['email' => ['These credentials do not match our records.']]);
        }

        // The app's role picker is only a door, never an authority: a mismatch is refused with the same
        // message as a wrong password, so it cannot be used to discover which role an email belongs to.
        if ($request->filled('role') && $user->role->value !== $request->input('role')) {
            throw ValidationException::withMessages(['email' => ['These credentials do not match our records.']]);
        }

        if (! $user->status->canSignIn()) {
            $invited = $user->status === UserStatus::Invited;

            return response()->json([
                'message' => $invited
                    ? 'Please finish activating your account using the invitation email.'
                    : 'Your account is not active. Please contact support.',
                'error' => ['code' => $invited ? 'account_not_activated' : 'account_inactive'],
            ], 403);
        }

        // Two-step verification. The password was right, so saying a code is needed leaks nothing; a wrong code is a plain failure.
        if ($mfa->mustEnrol($user)) {
            return response()->json([
                'message' => 'Two-step verification must be set up on the web console before you can sign in here.',
                'error' => ['code' => 'mfa_setup_required'],
            ], 403);
        }
        if ($user->hasMfa()) {
            if (! $request->filled('otp')) {
                return response()->json([
                    'message' => 'Enter the 6-digit code from your authenticator app.',
                    'error' => ['code' => 'mfa_required'],
                ], 422);
            }
            if (! $mfa->verify($user, (string) $request->input('otp'))) {
                throw ValidationException::withMessages(['otp' => ['That code is not right. Please try again.']]);
            }
        }

        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return $this->tokenResponse($user, $request->input('device_name'));
    }

    /** Rotate the current token: the old one is revoked and a fresh one issued. */
    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();
        $name = $user->currentAccessToken()->name;
        $user->currentAccessToken()->delete();

        return $this->tokenResponse($user, $name);
    }

    public function logout(Request $request): JsonResponse
    {
        // The app passes this device's push token so a signed-out phone stops receiving notifications.
        if (is_string($request->input('device_token')) && $request->input('device_token') !== '') {
            DeviceToken::where('token', $request->input('device_token'))->where('user_id', $request->user()->id)->delete();
        }

        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Signed out.']);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load(['customerProfile', 'doctorProfile.specialty', 'doctorProfile.user', 'permissions']));
    }

    public function updateMe(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();
        abort_unless($user->isPatient(), 403, 'Doctor profiles are managed by an administrator.');

        return new UserResource($this->patients->updateProfile($user, $request->validated()));
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->forceFill(['password' => $request->input('password'), 'must_change_password' => false])->save();

        // Sign out every other device.
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();

        return response()->json(['message' => 'Password updated.']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        // Active accounts get the reset link; an account still waiting for activation gets a fresh invitation link instead.
        app(\App\Services\AccountMailService::class)->sendPasswordLink((string) $request->input('email'));

        // Identical response whether or not the address exists.
        return response()->json(['message' => 'If that email is registered, a reset link is on its way.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'must_change_password' => false])->save();
                $user->tokens()->delete(); // revoke every session after a reset
                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => [__($status)]]);
        }

        return response()->json(['message' => 'Your password has been reset.']);
    }

    /** Confirms the six-digit code emailed at sign-up. */
    public function verifyEmail(Request $request, \App\Services\EmailCodeService $codes): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();

        if ($user->email_verified_at === null) {
            if (! $codes->verify($user->email, 'account', $data['code'])) {
                throw ValidationException::withMessages(['code' => ['That code is not right or has expired. Check the email or ask for a new code.']]);
            }
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return response()->json(['message' => 'Email verified.', 'user' => new UserResource($user->fresh())]);
    }

    public function resendVerification(Request $request, \App\Services\EmailCodeService $codes): JsonResponse
    {
        $user = $request->user();
        if ($user->email_verified_at === null) {
            $codes->send($user->email, 'account', $user->name);
        }

        return response()->json(['message' => 'We sent a new code to '.$user->email.'.']);
    }

    public function registerDevice(DeviceTokenRequest $request): JsonResponse
    {
        // A device token belongs to whoever signed in last on that device.
        DeviceToken::updateOrCreate(
            ['token' => $request->input('token')],
            ['user_id' => $request->user()->id, 'platform' => $request->input('platform'), 'last_used_at' => now()],
        );

        return response()->json(['message' => 'Device registered.'], 201);
    }

    public function removeDevice(DeviceTokenRequest $request): JsonResponse
    {
        DeviceToken::where('token', $request->input('token'))->where('user_id', $request->user()->id)->delete();

        return response()->json(['message' => 'Device removed.']);
    }

    private function tokenResponse(User $user, ?string $deviceName, int $status = 200): JsonResponse
    {
        $user->load(['customerProfile', 'doctorProfile.specialty', 'doctorProfile.user', 'permissions']);

        $token = $user->createToken($deviceName ?: 'mobile', ['*'], now()->addMinutes((int) config('sanctum.expiration') ?: 10080));

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => new UserResource($user),
        ], $status);
    }
}
