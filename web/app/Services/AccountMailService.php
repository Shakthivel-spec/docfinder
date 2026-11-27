<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\AccountWelcomeNotification;
use App\Support\AfterResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Password;
use Throwable;

/**
 * The account e-mails people wait for: the welcome e-mail after sign-up, the link of an account an administrator created,
 * and the "forgot password" link. Sending never breaks the request that triggered it: a mail server problem is reported to
 * the error log and the person is told the same neutral thing as always (so nothing reveals which e-mails are registered).
 */
class AccountMailService
{
    public function __construct(private readonly DoctorAccountService $invitations) {}

    /** Welcome e-mail for someone who signed up themselves (they already chose a password). Sent after the response. */
    public function welcome(User $user): void
    {
        AfterResponse::run(function () use ($user) {
            try {
                $user->notify(new AccountWelcomeNotification);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /** E-mail for an account an administrator created with a password: the sign-in email and a link to choose their own. */
    public function welcomeWithPasswordLink(User $user): void
    {
        AfterResponse::run(function () use ($user) {
            try {
                $token = Password::broker()->createToken($user);
                $url = route('password.reset', ['token' => $token, 'email' => $user->email]);
                $user->notify(new AccountWelcomeNotification($url));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * "Forgot password". Active accounts get the reset link. An account an administrator created that was never activated has
     * no password to reset, so it gets a fresh set-password invitation instead (before, nothing was sent at all). Unknown
     * addresses get nothing, and the caller shows the same message either way.
     */
    public function sendPasswordLink(string $email): void
    {
        $email = strtolower(trim($email));
        // After the response: sending can take seconds, and a visible delay only for registered addresses would reveal them.
        AfterResponse::run(fn () => $this->deliverPasswordLink($email));
    }

    private function deliverPasswordLink(string $email): void
    {
        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            return;
        }

        try {
            if ($user->status === UserStatus::Invited) {
                // At most one invitation every two minutes per person (each one revokes the earlier link).
                if (Cache::add('invite-resend:'.$user->id, 1, now()->addMinutes(2))) {
                    $this->invitations->invite($user);
                }

                return;
            }

            if ($user->status === UserStatus::Active) {
                Password::sendResetLink(['email' => $email]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
