<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Exceptions\BookingRuleException;
use App\Models\DoctorAvailability;
use App\Models\DoctorProfile;
use App\Models\User;
use App\Notifications\DoctorInvitationNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Doctor lifecycle. Doctors never self-register: an admin creates the account and invites them. */
class DoctorAccountService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * @param  array<string, mixed>  $data  validated user + profile fields
     * @param  list<array{weekday: int, start_time: string, end_time: string, type?: string}>  $hours
     */
    public function create(array $data, User $admin, array $hours = []): User
    {
        $hospitalId = $admin->scopedHospitalId() ?? (isset($data['hospital_id']) ? (int) $data['hospital_id'] : null);
        $this->assertWithinPlan($hospitalId);

        $doctor = DB::transaction(function () use ($data, $hours, $hospitalId) {
            $user = new User([
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
            ]);

            // No password yet: the doctor sets it through the invitation link.
            $user->forceFill([
                'role' => Role::Doctor,
                'status' => UserStatus::Invited,
                'password' => null,
                'hospital_id' => $hospitalId,
            ])->save();

            DoctorProfile::create($this->profileData($data) + ['user_id' => $user->id]);

            foreach ($hours as $row) {
                DoctorAvailability::create($row + ['doctor_id' => $user->id, 'type' => 'work']);
            }

            return $user;
        });

        $this->audit->record('doctor.created', $doctor, new: ['email' => $doctor->email, 'specialty_id' => $data['specialty_id']], actor: $admin);
        $this->invite($doctor);

        return $doctor->load('doctorProfile.specialty');
    }

    /** The hospital's subscription plan may cap the number of doctors. */
    private function assertWithinPlan(?int $hospitalId): void
    {
        $hospital = $hospitalId ? \App\Models\Hospital::with('plan')->find($hospitalId) : null;
        $max = $hospital?->plan?->max_doctors;

        if ($max !== null && $hospital->doctors()->count() >= $max) {
            throw new BookingRuleException('plan_limit_reached', "This hospital's plan allows up to {$max} doctors. Upgrade the plan to add more.");
        }
    }

    /** @param array<string, mixed> $data */
    public function update(User $doctor, array $data, User $admin): User
    {
        $original = $doctor->only(['name', 'email', 'phone']) + $doctor->doctorProfile->only([
            'specialty_id', 'consultation_fee', 'duration_minutes', 'buffer_minutes', 'approval_status', 'consultation_modes',
        ]);

        $emailChanged = strtolower($data['email']) !== $doctor->email;

        DB::transaction(function () use ($doctor, $data, $emailChanged) {
            // A new address means any link already mailed (possibly to the old, mistyped one) must die.
            if ($emailChanged && $doctor->status === UserStatus::Invited) {
                $doctor->forceFill(['invitation_nonce' => null]);
            }

            $doctor->fill([
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
            ])->save();

            $doctor->doctorProfile->update($this->profileData($data));
        });

        $profileKeys = array_diff(array_keys($original), ['name', 'email', 'phone']);
        $new = $doctor->only(['name', 'email', 'phone']) + $doctor->doctorProfile->fresh()->only($profileKeys);
        $changed = array_filter($new, fn ($v, $k) => $original[$k] !== $v, ARRAY_FILTER_USE_BOTH);

        if ($changed) {
            $this->audit->record('doctor.updated', $doctor, array_intersect_key($original, $changed), $changed, $admin);
        }

        return $doctor->fresh('doctorProfile.specialty');
    }

    /** Sends (or re-sends) the secure set-password invitation. Doctors and admin-created patients, until they activate. */
    public function invite(User $doctor): void
    {
        if ($doctor->status !== UserStatus::Invited) {
            throw new BookingRuleException('already_active', 'This person has already activated their account.');
        }

        // Every (re-)invitation replaces the nonce, which revokes all links sent before it.
        $doctor->forceFill(['invitation_nonce' => Str::random(40)])->save();

        $doctor->notify(new DoctorInvitationNotification);
    }

    /** The signed, expiring set-password link. It only works while it carries the doctor's CURRENT nonce. */
    public function invitationUrl(User $doctor, ?CarbonInterface $expiresAt = null): string
    {
        return URL::temporarySignedRoute(
            'invitation.show',
            $expiresAt ?? now()->addHours((int) config('doctorapp.invitation_ttl_hours')),
            ['user' => $doctor->id, 'n' => $doctor->invitation_nonce],
        );
    }

    public function invitationIsCurrent(User $doctor, ?string $nonce): bool
    {
        return in_array($doctor->role, [Role::Doctor, Role::Patient], true)
            && $doctor->status === UserStatus::Invited
            && filled($doctor->invitation_nonce)
            && is_string($nonce)
            && hash_equals($doctor->invitation_nonce, $nonce);
    }

    /** Completes the invitation: sets the password and activates the account. */
    public function acceptInvitation(User $doctor, string $password): User
    {
        if ($doctor->status !== UserStatus::Invited) {
            throw new BookingRuleException('invitation_used', 'This invitation has already been used.', 410);
        }

        $doctor->password = $password; // hashed by cast
        $doctor->forceFill([
            'invitation_nonce' => null,
            'status' => UserStatus::Active,
            'email_verified_at' => now(),
            'terms_accepted_at' => now(),
            'must_change_password' => false,
        ])->save();

        return $doctor;
    }

    public function activate(User $doctor, User $admin): void
    {
        // Also covers Invited -> deactivated -> activated, which would otherwise skip setting a password.
        if ($doctor->status === UserStatus::Invited || $doctor->password === null) {
            throw new BookingRuleException('not_activated', 'This doctor has not accepted the invitation yet. Resend the invitation instead.');
        }

        $doctor->forceFill(['status' => UserStatus::Active])->save();
        $this->audit->record('doctor.activated', $doctor, actor: $admin);
    }

    /** Deactivation takes effect immediately: API tokens are revoked and EnsureAccountActive blocks sessions. */
    public function deactivate(User $doctor, User $admin): void
    {
        $doctor->forceFill(['status' => UserStatus::Inactive])->save();
        $doctor->tokens()->delete();
        $this->audit->record('doctor.deactivated', $doctor, actor: $admin);
    }

    /** @return array<string, mixed> */
    private function profileData(array $data): array
    {
        return collect($data)->only([
            'specialty_id', 'title', 'qualifications', 'experience_years', 'bio', 'license_number',
            'consultation_fee', 'duration_minutes', 'buffer_minutes', 'consultation_modes',
            'can_manage_availability', 'approval_status', 'profile_photo',
        ])->all();
    }
}
