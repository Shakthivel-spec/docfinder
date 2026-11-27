<?php

namespace App\Models;

use App\Enums\VideoSessionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VideoSession extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => VideoSessionStatus::class,
            'doctor_joined_at' => 'datetime',
            'patient_joined_at' => 'datetime',
            'doctor_left_at' => 'datetime',
            'patient_left_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(VideoSessionEvent::class);
    }
}
