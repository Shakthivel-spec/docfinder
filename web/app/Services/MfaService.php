<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Two-step verification for staff. A secret is created first (not yet enforced); it only turns on once the user proves their
 * authenticator app works by entering a code. Ten single-use recovery codes are shown once and stored hashed.
 */
class MfaService
{
    public const RECOVERY_CODES = 10;

    public function __construct(private readonly TotpService $totp, private readonly AuditService $audit) {}

    /** Super admins must use it when the deployment says so (MFA_ENFORCE_SUPER_ADMINS). */
    public function required(User $user): bool
    {
        return (bool) config('doctorapp.mfa.enforce_super_admins') && $user->isSuperAdmin();
    }

    /** True when the user still has to enrol before using the console. */
    public function mustEnrol(User $user): bool
    {
        return $this->required($user) && ! $user->hasMfa();
    }

    /** Start (or restart) enrolment: a fresh secret that is inactive until confirm(). */
    public function begin(User $user): string
    {
        $secret = $this->totp->generateSecret();
        $user->forceFill(['mfa_secret' => $secret, 'mfa_confirmed_at' => null, 'mfa_recovery_codes' => null, 'mfa_last_step' => null])->save();

        return $secret;
    }

    public function uri(User $user): ?string
    {
        return $user->mfa_secret ? $this->totp->uri($user->mfa_secret, $user->email, config('app.name', 'Doctor Around')) : null;
    }

    /** @return list<string>|null the recovery codes (shown once), or null when the code was wrong */
    public function confirm(User $user, string $code): ?array
    {
        if (! $user->mfa_secret || $user->hasMfa()) {
            return null;
        }
        $step = $this->totp->verify($user->mfa_secret, $code);
        if ($step === null) {
            return null;
        }

        $codes = $this->newRecoveryCodes($user);
        $user->forceFill(['mfa_confirmed_at' => now(), 'mfa_last_step' => $step])->save();
        $this->audit->record('mfa.enabled', $user, [], [], $user);

        return $codes;
    }

    /** A current authenticator code, or an unused recovery code (which is then burnt). */
    public function verify(User $user, string $code): bool
    {
        if (! $user->hasMfa()) {
            return true;
        }
        $code = trim($code);

        if (preg_match('/^\s*\d{3}\s?\d{3}\s*$/', $code)) {
            $step = $this->totp->verify($user->mfa_secret, $code);
            // An already-used step is a replay (someone who saw the code over a shoulder, or a retried request).
            if ($step !== null && ($user->mfa_last_step === null || $step > $user->mfa_last_step)) {
                $user->forceFill(['mfa_last_step' => $step])->saveQuietly();

                return true;
            }

            return false;
        }

        return $this->useRecoveryCode($user, $code);
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = $this->newRecoveryCodes($user);
        $user->save();
        $this->audit->record('mfa.recovery_codes_regenerated', $user, [], [], $user);

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill(['mfa_secret' => null, 'mfa_confirmed_at' => null, 'mfa_recovery_codes' => null, 'mfa_last_step' => null])->save();
        $this->audit->record('mfa.disabled', $user, [], [], $user);
    }

    public function recoveryCodesLeft(User $user): int
    {
        return count($user->mfa_recovery_codes ?? []);
    }

    /** @return list<string> */
    private function newRecoveryCodes(User $user): array
    {
        $plain = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $plain[] = strtolower(Str::random(5).'-'.Str::random(5));
        }
        $user->mfa_recovery_codes = array_map(fn ($c) => Hash::make($c), $plain);

        return $plain;
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        $code = strtolower($code);
        $hashes = $user->mfa_recovery_codes ?? [];
        foreach ($hashes as $i => $hash) {
            if (Hash::check($code, $hash)) {
                unset($hashes[$i]);
                $user->forceFill(['mfa_recovery_codes' => array_values($hashes)])->saveQuietly();
                $this->audit->record('mfa.recovery_code_used', $user, [], [], $user);

                return true;
            }
        }

        return false;
    }
}
