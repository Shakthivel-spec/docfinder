<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['meta'];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'meta' => 'array',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    public function isGateway(): bool
    {
        return $this->provider === 'phonepe';
    }

    /** The amount in paise, as PhonePe expects it. */
    public function amountPaise(): int
    {
        return $this->amount * 100;
    }

    public function isOpen(): bool
    {
        return $this->status === PaymentStatus::Pending && (! $this->expires_at || $this->expires_at->isFuture());
    }
}
