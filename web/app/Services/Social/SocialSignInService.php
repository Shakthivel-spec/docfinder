<?php

namespace App\Services\Social;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\CustomerProfile;
use App\Models\SocialIdentity;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Decides WHICH Doctor Around account a verified Google / Microsoft identity signs in to, for one portal (admin, doctor or patient).
 *
 *  - The identity (provider + the provider's own subject id) is linked to a user the first time; after that it matches even if
 *    the person changes their email at the provider. Otherwise the verified email finds the account: never a second account.
 *  - The portal is a door, not an authority: an account is only ever signed in to ITS OWN portal. A patient email on the doctor
 *    login (or the other way round) is refused, and a role is never changed by signing in.
 *  - Accounts follow their normal life-cycle: inactive or not-yet-activated accounts are refused here exactly as with a password.
 *  - Only PATIENTS can be created by signing in (they self-register in the app too, with a verified email). Doctors are added by
 *    a hospital administrator and admins by a super admin: no account, no sign-in.
 */
class SocialSignInService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * @param  array{provider: string, sub: string, email: string, name: ?string}  $identity  VERIFIED by SocialIdentityVerifier
     * @return array{user: User, created: bool}
     */
    public function resolve(array $identity, Role $portal): array
    {
        $provider = $identity['provider'];

        $linked = SocialIdentity::query()->where('provider', $provider)->where('provider_user_id', $identity['sub'])->first();
        $user = $linked?->user ?? User::query()->where('email', $identity['email'])->first();

        if (! $user) {
            if (User::withTrashed()->where('email', $identity['email'])->exists()) {
                throw new SocialSignInException('account_unavailable', 'Your account is not active. Please contact support.');
            }

            return $this->register($identity, $portal);
        }

        if ($user->trashed()) {
            throw new SocialSignInException('account_unavailable', 'Your account is not active. Please contact support.');
        }
        if ($user->role !== $portal) {
            throw new SocialSignInException('wrong_portal', $this->wrongPortalMessage($user->role, $portal));
        }
        if (! $user->status->canSignIn()) {
            throw new SocialSignInException($user->status === UserStatus::Invited ? 'account_not_activated' : 'account_inactive',
                $user->status === UserStatus::Invited
                    ? 'Please finish activating your account using the link in your invitation email first.'
                    : 'Your account is not active. Please contact support.');
        }
        // The same provider account must not be attached to two people, and one person has one account per provider.
        if ($linked && $linked->user_id !== $user->id) {
            throw new SocialSignInException('identity_conflict', 'That sign-in is already linked to another account.');
        }

        $this->link($user, $identity);
        // The provider has proven the mailbox: booking requires a verified address.
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->saveQuietly();
        }
        $this->audit->record('login.'.$provider, $user, [], [], $user);

        return ['user' => $user, 'created' => false];
    }

    // ---------------------------------------------------------------------------------------------------------------

    /** @return array{user: User, created: bool} */
    private function register(array $identity, Role $portal): array
    {
        if ($portal !== Role::Patient) {
            throw new SocialSignInException('not_registered', $portal === Role::Doctor
                ? 'No doctor account exists for that email address. Doctor accounts are created by your hospital administrator.'
                : 'That account is not linked to a Doctor Around admin login. Ask your administrator to add your email address.');
        }

        try {
            $user = DB::transaction(function () use ($identity) {
                $user = new User(['name' => $identity['name'] ?: strstr($identity['email'], '@', true), 'email' => $identity['email']]);
                // No password: this account signs in with the provider (or sets a password through "Forgot password").
                $user->forceFill(['role' => Role::Patient, 'status' => UserStatus::Active, 'terms_accepted_at' => now(), 'email_verified_at' => now(), 'password' => null])->save();
                CustomerProfile::create(['user_id' => $user->id]);
                $this->link($user, $identity);

                return $user;
            });
        } catch (QueryException $e) {
            // Two sign-ins at the same moment: the other one created it, so this one signs in to it.
            if (($e->errorInfo[1] ?? null) === 1062 && ($existing = User::where('email', $identity['email'])->first())) {
                return $this->resolve($identity, $portal);
            }
            throw $e;
        }

        $this->audit->record('account.registered_'.$identity['provider'], $user, [], ['email' => $user->email], $user);

        return ['user' => $user, 'created' => true];
    }

    private function link(User $user, array $identity): void
    {
        SocialIdentity::updateOrCreate(
            ['user_id' => $user->id, 'provider' => $identity['provider']],
            ['provider_user_id' => $identity['sub'], 'email' => $identity['email'], 'last_login_at' => now()],
        );
    }

    private function wrongPortalMessage(Role $actual, Role $portal): string
    {
        $where = match ($actual) {
            Role::Admin => 'the administrator sign-in',
            Role::Doctor => 'the doctor sign-in',
            Role::Patient => 'the patient sign-in',
        };

        return "That email belongs to a {$actual->value} account, not a {$portal->value} account. Please use {$where}.";
    }
}
