<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Enums\PaymentStatus;
use App\Enums\SessionOutcome;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Appointment extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Guarded instead of fillable: appointments are only ever written by BookingService,
     * never from a request payload.
     */
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => AppointmentStatus::class,
            'payment_status' => PaymentStatus::class,
            'mode' => ConsultationMode::class,
            'outcome' => SessionOutcome::class,
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expires_at' => 'datetime',
            'reminder_24h_sent_at' => 'datetime',
            'reminder_1h_sent_at' => 'datetime',
            'reminder_join_sent_at' => 'datetime',
            'reminder_30m_sent_at' => 'datetime',
            'reminder_10m_sent_at' => 'datetime',
            'reminder_start_sent_at' => 'datetime',
            'overrun_notified_at' => 'datetime',
            'patient_checked_in_at' => 'datetime',
            'doctor_checked_in_at' => 'datetime',
            'delay_notified_at' => 'datetime',
            'estimated_start_at' => 'datetime',
            'delay_minutes' => 'integer',
            'fee_amount' => 'integer',
            'duration_minutes' => 'integer',
            'buffer_minutes' => 'integer',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id')->withTrashed();
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id')->withTrashed();
    }

    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class)->withTrashed();
    }

    public function events(): HasMany
    {
        return $this->hasMany(AppointmentEvent::class)->orderBy('created_at')->orderBy('id');
    }

    /** Every Super Admin time override of this appointment (old and new time, who, why), oldest first in the history. */
    public function timeChanges(): HasMany
    {
        return $this->hasMany(AppointmentTimeChange::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(AppointmentReminder::class)->orderBy('scheduled_for')->orderBy('id');
    }

    public function supportRequests(): HasMany
    {
        return $this->hasMany(SupportRequest::class);
    }

    public function videoSession(): HasOne
    {
        return $this->hasOne(VideoSession::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function rescheduledFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rescheduled_from_id');
    }

    // --- scopes ----------------------------------------------------------

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    /** Appointments of the admin's own hospital (all of them for a super admin). */
    public function scopeVisibleToAdmin(Builder $query, User $admin): Builder
    {
        $hospitalId = $admin->scopedHospitalId();

        return $hospitalId === null ? $query : $query->where('appointments.hospital_id', $hospitalId);
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->whereIn('status', array_column(AppointmentStatus::upcoming(), 'value'))
            ->where('ends_at', '>=', now());
    }

    public function scopePast(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereIn('status', array_column(AppointmentStatus::past(), 'value'))
                ->orWhere('ends_at', '<', now());
        });
    }

    public function scopeForParticipant(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('patient_id', $user->id)->orWhere('doctor_id', $user->id));
    }

    // --- time helpers ----------------------------------------------------

    /** Start time expressed in the platform timezone. */
    public function startsAtLocal(): CarbonImmutable
    {
        return CarbonImmutable::instance($this->starts_at)->setTimezone(app(SettingsService::class)->timezone());
    }

    public function endsAtLocal(): CarbonImmutable
    {
        return CarbonImmutable::instance($this->ends_at)->setTimezone(app(SettingsService::class)->timezone());
    }

    /** Start time in the given user timezone (falls back to the platform timezone). */
    public function startsAtFor(?string $timezone): CarbonImmutable
    {
        return CarbonImmutable::instance($this->starts_at)->setTimezone($timezone ?: app(SettingsService::class)->timezone());
    }

    public function isFinished(): bool
    {
        return $this->status->isTerminal();
    }

    public function holdsSlot(): bool
    {
        return $this->status->holdsSlot();
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }
}
