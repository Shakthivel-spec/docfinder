<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * role, status and is_super_admin are deliberately NOT mass assignable so a
     * request payload can never escalate privileges.
     *
     * @var list<string>
     */
    protected $fillable = ['name', 'email', 'phone', 'password'];

    protected $hidden = ['password', 'remember_token', 'invitation_nonce', 'mfa_secret', 'mfa_recovery_codes', 'mfa_last_step'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'status' => UserStatus::class,
            'is_super_admin' => 'boolean',
            'must_change_password' => 'boolean',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
            'mfa_confirmed_at' => 'datetime',
        ];
    }

    /** The reset e-mail with a clear button and expiry (see ResetPasswordNotification). */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\ResetPasswordNotification($token));
    }

    /** Two-step verification is on once the authenticator app has proven itself (a bare secret is just a started set-up). */
    public function hasMfa(): bool
    {
        return $this->mfa_confirmed_at !== null && $this->mfa_secret !== null;
    }

    // --- relations -------------------------------------------------------

    public function customerProfile(): HasOne
    {
        return $this->hasOne(CustomerProfile::class);
    }

    public function doctorProfile(): HasOne
    {
        return $this->hasOne(DoctorProfile::class);
    }

    public function availability(): HasMany
    {
        return $this->hasMany(DoctorAvailability::class, 'doctor_id');
    }

    public function unavailableDates(): HasMany
    {
        return $this->hasMany(DoctorUnavailableDate::class, 'doctor_id');
    }

    public function patientAppointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'patient_id');
    }

    public function doctorAppointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'doctor_id');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    public function adminRole(): BelongsTo
    {
        return $this->belongsTo(AdminRole::class);
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    // --- role helpers ----------------------------------------------------

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isDoctor(): bool
    {
        return $this->role === Role::Doctor;
    }

    public function isPatient(): bool
    {
        return $this->role === Role::Patient;
    }

    /** The profile photo URL (doctors and patients set their own), or null. */
    public function photoUrl(): ?string
    {
        $path = match (true) {
            $this->isDoctor() => $this->doctorProfile?->profile_photo,
            $this->isPatient() => $this->customerProfile?->profile_photo,
            default => $this->profile_photo, // administrators
        };

        return $path ? Storage::disk('public')->url($path) : null;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /** Super admins hold every permission; other admins need the explicit grant. */
    /**
     * Password check that costs the same whether or not the account exists (and has a password), so response
     * time doesn't reveal which emails are registered.
     */
    public static function passwordMatches(?self $user, string $plain): bool
    {
        // A valid bcrypt hash of a random string, only used to burn the same amount of time.
        $dummy = '$2y$12$XPirsmWHj88PLGRR5yK4AOS4dSBxJ2Z1RZ/cVNrJkQFd85AKjAZ8S';
        $hash = $user?->password ?: $dummy;

        return \Illuminate\Support\Facades\Hash::check($plain, $hash) && $user?->password !== null;
    }

    /** True for a platform super admin (no hospital; sees everything). */
    public function isSuperAdmin(): bool
    {
        return $this->isAdmin() && $this->is_super_admin;
    }

    /** True for an admin who belongs to one hospital and may only ever see that hospital's data. */
    public function isHospitalAdmin(): bool
    {
        return $this->isAdmin() && ! $this->is_super_admin;
    }

    /**
     * The hospital this admin is confined to, or null for a super admin (all hospitals).
     * A non-super admin with no hospital is confined to NOTHING (id 0), never to everything: fail closed.
     */
    public function scopedHospitalId(): ?int
    {
        if ($this->isSuperAdmin()) {
            return null;
        }

        return $this->hospital_id ?? 0;
    }

    /** @return list<string> every granted key: direct grants plus the assigned role, with legacy keys expanded */
    private function grantedKeys(): array
    {
        $this->loadMissing('permissions', 'adminRole.permissions');

        return Permission::expand(
            $this->permissions->pluck('key')->merge($this->adminRole?->permissions->pluck('key') ?? [])
        );
    }

    public function hasPermission(string $key): bool
    {
        if (! $this->isAdmin()) {
            return false;
        }

        if ($this->is_super_admin) {
            return true;
        }

        return in_array(Permission::normalize($key), $this->grantedKeys(), true);
    }

    /** @return list<string> */
    public function permissionKeys(): array
    {
        if (! $this->isAdmin()) {
            return [];
        }

        $keys = $this->is_super_admin ? array_keys(Permission::CATALOG) : $this->grantedKeys();

        // Older app builds look for the legacy "manage_x" names: offer one for every module the admin can open.
        foreach (Permission::LEGACY as $legacy => $module) {
            if (in_array($module.'.view', $keys, true)) {
                $keys[] = $legacy;
            }
        }

        return array_values(array_unique($keys));
    }

    /** Timezone used when showing times to this user: their own (patients) or the platform's. */
    public function displayTimezone(): string
    {
        return $this->customerProfile?->timezone ?: app(\App\Services\SettingsService::class)->timezone();
    }

    public function getInitialsAttribute(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))
            ->filter()
            ->take(2)
            ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }

    // --- scopes ----------------------------------------------------------

    public function scopeRole(Builder $query, Role $role): Builder
    {
        return $query->where('role', $role->value);
    }

    /**
     * Restricts to what an admin may see: everything for a super admin; for a hospital admin their own hospital's
     * staff, and patients who belong to it or have booked there. Always applied by the admin controllers.
     */
    public function scopeVisibleToAdmin(Builder $query, self $admin): Builder
    {
        $hospitalId = $admin->scopedHospitalId();
        if ($hospitalId === null) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where('users.hospital_id', $hospitalId)
            ->orWhereIn('users.id', Appointment::query()->where('hospital_id', $hospitalId)->select('patient_id')));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', UserStatus::Active->value);
    }
}
