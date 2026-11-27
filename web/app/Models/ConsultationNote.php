<?php

namespace App\Models;

use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationNote extends Model
{
    public const DRAFT = 'draft';

    public const FINAL = 'final';

    /** The clinical text fields, in the order they appear in the editor, the detail screen and the PDF. */
    public const TEXT_FIELDS = [
        'chief_complaints', 'symptoms', 'diagnosis', 'clinical_observations',
        'treatment_plan', 'follow_up_instructions', 'additional_notes',
    ];

    /** Ownership and status are set by the service, never from a request payload. */
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'consultation_date' => 'datetime',
            'follow_up_date' => 'date',
            'finalized_at' => 'datetime',
            'prescribed_medicines' => 'array',
            'revision' => 'integer',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class)->withTrashed();
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id')->withTrashed();
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id')->withTrashed();
    }

    public function isFinal(): bool
    {
        return $this->status === self::FINAL;
    }

    public function consultationDateLocal(): CarbonImmutable
    {
        return CarbonImmutable::instance($this->consultation_date)->setTimezone(app(SettingsService::class)->timezone());
    }

    public function scopeFinal(Builder $query): Builder
    {
        return $query->where('status', self::FINAL);
    }
}
