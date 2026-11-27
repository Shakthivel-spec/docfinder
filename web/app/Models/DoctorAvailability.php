<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorAvailability extends Model
{
    protected $table = 'doctor_availability';

    public const WORK = 'work';

    public const BREAK = 'break';

    protected $fillable = ['doctor_id', 'weekday', 'start_time', 'end_time', 'type'];

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    /** "HH:MM" regardless of whether the driver returns HH:MM or HH:MM:SS. */
    public function startHm(): string
    {
        return substr($this->start_time, 0, 5);
    }

    public function endHm(): string
    {
        return substr($this->end_time, 0, 5);
    }
}
