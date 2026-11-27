<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The processing record of one reminder (30 min before, 10 min before, at the start) for one appointment time. */
class AppointmentReminder extends Model
{
    public const SCHEDULED = 'scheduled';
    public const QUEUED = 'queued';
    public const SENT = 'sent';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scheduled_for' => 'datetime', 'queued_at' => 'datetime', 'sent_at' => 'datetime', 'attempts' => 'integer'];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class)->withTrashed();
    }
}
