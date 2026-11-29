<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\CustomerProfile;
use App\Models\DoctorAvailability;
use App\Models\DoctorProfile;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->unique()->numerify('+91##########'),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    // role / status are guarded from mass assignment, so states use afterMaking-free forceFill via attributes
    // set through the factory's raw insert path (Factory::create bypasses $fillable via forceFill).

    public function patient(): static
    {
        return $this->state(['role' => Role::Patient->value, 'status' => UserStatus::Active->value])
            ->afterCreating(fn (User $u) => CustomerProfile::firstOrCreate(['user_id' => $u->id]));
    }

    public function admin(bool $super = true): static
    {
        return $this->state([
            'role' => Role::Admin->value,
            'status' => UserStatus::Active->value,
            'is_super_admin' => $super,
            'hospital_id' => $super ? null : fn () => self::defaultHospitalId(),
        ]);
    }

    /**
     * An approved, bookable doctor. By default works every day 09:00-17:00 with a 13:00-14:00 break,
     * 30 minute sessions and no buffer.
     */
    public function doctor(array $profile = [], bool $withHours = true): static
    {
        return $this->state(['role' => Role::Doctor->value, 'status' => UserStatus::Active->value, 'hospital_id' => fn () => self::defaultHospitalId()])
            ->afterCreating(function (User $user) use ($profile, $withHours) {
                $specialty = isset($profile['specialty_id'])
                    ? Specialty::find($profile['specialty_id'])
                    : Specialty::firstOrCreate(['name' => 'General Medicine'], ['slug' => 'general-medicine']);

                DoctorProfile::create(array_merge([
                    'user_id' => $user->id,
                    'specialty_id' => $specialty->id,
                    'qualifications' => 'MBBS, MD',
                    'experience_years' => 8,
                    'bio' => 'Experienced physician.',
                    'consultation_fee' => 500,
                    'duration_minutes' => 30,
                    'buffer_minutes' => 0,
                    'consultation_modes' => ['video'],
                    'can_manage_availability' => true,
                    'approval_status' => 'approved',
                ], $profile));

                if ($withHours) {
                    foreach (range(0, 6) as $weekday) {
                        DoctorAvailability::create(['doctor_id' => $user->id, 'weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '17:00', 'type' => 'work']);
                        DoctorAvailability::create(['doctor_id' => $user->id, 'weekday' => $weekday, 'start_time' => '13:00', 'end_time' => '14:00', 'type' => 'break']);
                    }
                }
            });
    }

    /** The hospital that tests (and the dev seeder) put doctors and hospital admins in unless they pick another. */
    public static function defaultHospitalId(): int
    {
        return \App\Models\Hospital::firstOrCreate(
            ['slug' => 'doctorapp-clinic'],
            ['name' => 'Doctor Around Clinic', 'status' => 'active', 'subscription_status' => 'active'],
        )->id;
    }

    public function inactive(): static
    {
        return $this->state(['status' => UserStatus::Inactive->value]);
    }
}
