<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionInvoice extends Model
{
    public const OPEN = 'open';

    public const PAID = 'paid';

    public const VOID = 'void';

    public const METHODS = ['bank_transfer' => 'Bank transfer', 'upi' => 'UPI', 'cash' => 'Cash', 'other' => 'Other'];

    protected $fillable = [
        'number', 'hospital_id', 'subscription_plan_id', 'plan_name', 'period_start', 'period_end', 'amount', 'currency',
        'status', 'due_date', 'paid_at', 'payment_method', 'payment_reference', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'due_date' => 'date', 'paid_at' => 'datetime', 'amount' => 'integer'];
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class)->withTrashed();
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_date->isPast() && ! $this->due_date->isToday();
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->where('status', self::OPEN);
    }
}
