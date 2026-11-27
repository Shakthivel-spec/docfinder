<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One Super Admin change of an appointment's time: what it was, what it became, who did it and why. Never edited or deleted. */
class AppointmentTimeChange extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'old_starts_at' => 'datetime', 'old_ends_at' => 'datetime', 'new_starts_at' => 'datetime', 'new_ends_at' => 'datetime',
            'old_duration_minutes' => 'integer', 'new_duration_minutes' => 'integer', 'created_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class)->withTrashed();
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }
}
