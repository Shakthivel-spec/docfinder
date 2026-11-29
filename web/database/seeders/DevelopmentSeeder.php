<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\CustomerProfile;
use App\Models\DoctorAvailability;
use App\Models\DoctorProfile;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Local-development sample data: 1 super admin, a demo hospital with its hospital admin, 4 doctors with weekly hours,
 * 2 patients.
 * Password comes from DEV_SEED_PASSWORD, or is generated and printed once.
 */
class DevelopmentSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('DEV_SEED_PASSWORD') ?: 'Dev-'.Str::random(10).'9';
        $generated = ! env('DEV_SEED_PASSWORD');

        $this->account('Admin User', 'admin@doctorapp.test', Role::Admin, $password, ['is_super_admin' => true]);

        // One demo hospital owns the sample doctors; its administrator sees only this hospital's data.
        $hospital = \App\Models\Hospital::firstOrCreate(['slug' => 'doctorapp-clinic'], [
            'name' => 'Doctor Around Clinic', 'city' => 'Chennai', 'status' => 'active', 'subscription_status' => 'active',
        ]);
        $this->account('Hospital Admin', 'hospital@doctorapp.test', Role::Admin, $password, [
            'is_super_admin' => false, 'hospital_id' => $hospital->id,
            'admin_role_id' => \App\Models\AdminRole::where('key', 'hospital-admin')->value('id'),
        ]);

        $doctors = [
            ['Dr. Asha Menon', 'asha@doctorapp.test', 'General Medicine', 'MBBS, MD (Internal Medicine)', 12, 600, 30, 0],
            ['Dr. Rohan Iyer', 'rohan@doctorapp.test', 'Psychiatry & Therapy', 'MBBS, MD (Psychiatry)', 9, 1200, 45, 15],
            ['Dr. Meera Nair', 'meera@doctorapp.test', 'Dermatology', 'MBBS, DDVL', 7, 800, 20, 0],
            ['Dr. Karthik Raja', 'karthik@doctorapp.test', 'Physiotherapy', 'BPT, MPT (Ortho)', 10, 700, 30, 10],
        ];

        foreach ($doctors as [$name, $email, $specialty, $qualifications, $years, $fee, $duration, $buffer]) {
            $user = $this->account($name, $email, Role::Doctor, $password, ['hospital_id' => $hospital->id]);

            DoctorProfile::updateOrCreate(['user_id' => $user->id], [
                'specialty_id' => Specialty::where('name', $specialty)->value('id'),
                'qualifications' => $qualifications,
                'experience_years' => $years,
                'bio' => "{$name} offers online consultations with a patient-first approach.",
                'consultation_fee' => $fee,
                'duration_minutes' => $duration,
                'buffer_minutes' => $buffer,
                'consultation_modes' => ['video'],
                'can_manage_availability' => true,
                'approval_status' => 'approved',
            ]);

            if (! DoctorAvailability::where('doctor_id', $user->id)->exists()) {
                foreach ([1, 2, 3, 4, 5] as $weekday) { // Monday-Friday
                    DoctorAvailability::create(['doctor_id' => $user->id, 'weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '17:00', 'type' => 'work']);
                    DoctorAvailability::create(['doctor_id' => $user->id, 'weekday' => $weekday, 'start_time' => '13:00', 'end_time' => '14:00', 'type' => 'break']);
                }
                DoctorAvailability::create(['doctor_id' => $user->id, 'weekday' => 6, 'start_time' => '10:00', 'end_time' => '13:00', 'type' => 'work']);
            }
        }

        foreach ([['Priya Sharma', 'priya@doctorapp.test'], ['Arjun Das', 'arjun@doctorapp.test']] as [$name, $email]) {
            $patient = $this->account($name, $email, Role::Patient, $password);
            CustomerProfile::firstOrCreate(['user_id' => $patient->id]);
        }

        if ($generated && $this->command) {
            $this->command->warn('Development accounts created. Shared password (shown once): '.$password);
            $this->command->line('  admin@doctorapp.test (super admin) | hospital@doctorapp.test (hospital admin) | asha@doctorapp.test (doctor) | priya@doctorapp.test (patient)');
            $this->command->line('  Set DEV_SEED_PASSWORD in .env to choose your own.');
        }
    }

    private function account(string $name, string $email, Role $role, string $password, array $extra = []): User
    {
        $user = User::withTrashed()->firstOrNew(['email' => $email]);

        // Guarded attributes are assigned explicitly: this is trusted seeding code, not request input.
        $user->forceFill([
            'name' => $name,
            'role' => $role,
            'status' => UserStatus::Active,
            'email_verified_at' => now(),
            'terms_accepted_at' => now(),
            'password' => $user->exists ? $user->password : Hash::make($password),
        ] + $extra)->save();

        return $user;
    }
}
