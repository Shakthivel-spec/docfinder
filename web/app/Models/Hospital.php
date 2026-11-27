<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Hospital extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'slug', 'status', 'email', 'phone', 'address', 'city', 'subscription_plan_id', 'subscription_status', 'subscription_ends_at', 'settings'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'subscription_ends_at' => 'datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function doctors(): HasMany
    {
        return $this->hasMany(User::class)->where('role', 'doctor');
    }

    public function admins(): HasMany
    {
        return $this->hasMany(User::class)->where('role', 'admin');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->subscriptionUsable();
    }

    /** An expired or cancelled subscription stops new bookings (existing appointments are never touched). */
    public function subscriptionUsable(): bool
    {
        if (in_array($this->subscription_status, ['expired', 'cancelled'], true)) {
            return false;
        }

        return ! ($this->subscription_ends_at && $this->subscription_ends_at->isPast() && $this->subscription_status !== 'active');
    }

    public function scopeBookable(Builder $query): Builder
    {
        return $query->where('status', 'active')->whereNotIn('subscription_status', ['expired', 'cancelled']);
    }
}
