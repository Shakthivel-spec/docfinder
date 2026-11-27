<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PatientAccountService
{
    public function __construct(private readonly AuditService $audit, private readonly DoctorAccountService $invitations) {}

    /**
     * Self-registration (mobile app). The role is fixed to patient here: there is no code path by which
     * a registration payload can create a doctor or admin.
     *
     * @param  array{name: string, email: string, phone?: ?string, password: string, timezone?: ?string}  $data
     */
    public function register(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = new User([
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'], // hashed by the model cast
            ]);

            $user->forceFill([
                'role' => Role::Patient,
                'status' => UserStatus::Active,
                'terms_accepted_at' => now(),
            ])->save();

            CustomerProfile::create([
                'user_id' => $user->id,
                'timezone' => $data['timezone'] ?? null,
            ]);

            return $user;
        });
    }

    /**
     * Provisioning by an admin (for example a walk-in patient). No password is set: the patient receives the same
     * signed set-password link as a doctor and then signs in on the app.
     *
     * @param  array{name: string, email: string, phone?: ?string, date_of_birth?: ?string, gender?: ?string}  $data
     */
    public function createByAdmin(array $data, User $admin): User
    {
        $hospitalId = $admin->scopedHospitalId(); // a walk-in patient belongs to the hospital that registered them
        $patient = DB::transaction(function () use ($data, $hospitalId) {
            $user = new User([
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
            ]);

            $user->forceFill(['role' => Role::Patient, 'status' => UserStatus::Invited, 'password' => null, 'hospital_id' => $hospitalId])->save();

            CustomerProfile::create([
                'user_id' => $user->id,
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'gender' => $data['gender'] ?? null,
            ]);

            return $user;
        });

        $this->audit->record('patient.created', $patient, new: ['email' => $patient->email], actor: $admin);
        $this->invitations->invite($patient);

        return $patient;
    }

    /** Admin edit of the basics. Changing the address of a not-yet-activated patient revokes the old link. */
    public function updateByAdmin(User $patient, array $data, User $admin): User
    {
        $original = $patient->only(['name', 'email', 'phone']);
        $email = strtolower($data['email']);

        DB::transaction(function () use ($patient, $data, $email) {
            if ($email !== $patient->email && $patient->status === UserStatus::Invited) {
                $patient->forceFill(['invitation_nonce' => null]);
            }

            $patient->fill(['name' => $data['name'], 'email' => $email, 'phone' => $data['phone'] ?? null])->save();
            $patient->customerProfile()->updateOrCreate([], [
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'gender' => $data['gender'] ?? null,
            ]);
        });

        $changed = array_filter($patient->only(['name', 'email', 'phone']), fn ($v, $k) => $original[$k] !== $v, ARRAY_FILTER_USE_BOTH);
        if ($changed) {
            $this->audit->record('patient.updated', $patient, array_intersect_key($original, $changed), $changed, $admin);
        }

        return $patient->fresh('customerProfile');
    }

    public function updateProfile(User $user, array $data): User
    {
        DB::transaction(function () use ($user, $data) {
            $user->fill(array_intersect_key($data, array_flip(['name', 'phone'])))->save();

            $user->customerProfile()->updateOrCreate([], array_intersect_key(
                $data,
                array_flip(['date_of_birth', 'gender', 'timezone'])
            ));
        });

        return $user->fresh('customerProfile');
    }
}
