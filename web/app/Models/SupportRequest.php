<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A support conversation a patient or a doctor opens (usually about one appointment) with the platform's support staff. */
class SupportRequest extends Model
{
    public const OPEN = 'open';
    public const IN_PROGRESS = 'in_progress';
    public const WAITING = 'waiting_for_user';
    public const RESOLVED = 'resolved';
    public const CLOSED = 'closed';

    public const STATUSES = [
        self::OPEN => 'Open',
        self::IN_PROGRESS => 'In progress',
        self::WAITING => 'Waiting for user',
        self::RESOLVED => 'Resolved',
        self::CLOSED => 'Closed',
    ];

    public const CATEGORIES = [
        'time_change' => 'Appointment time change',
        'reschedule' => 'Reschedule assistance',
        'cancellation' => 'Cancellation assistance',
        'doctor_availability' => 'Doctor availability issue',
        'payment' => 'Payment issue',
        'video' => 'Video consultation issue',
        'other' => 'Other appointment-related issue',
        // Google Play requires an account-deletion path inside the app: this request reaches the same support inbox.
        'account_deletion' => 'Delete my account / my data',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'requester_read_at' => 'datetime', 'staff_read_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id')->withTrashed();
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class)->withTrashed();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class)->orderBy('id');
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    public function isOpenForReplies(): bool
    {
        return $this->status !== self::CLOSED;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', $this->status));
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst(str_replace('_', ' ', $this->category));
    }

    /** Requests of the admin's own hospital (all of them for a super admin). */
    public function scopeVisibleToAdmin(Builder $query, User $admin): Builder
    {
        $hospitalId = $admin->scopedHospitalId();

        return $hospitalId === null ? $query : $query->where('support_requests.hospital_id', $hospitalId);
    }

    /** Staff-side unread: the requester wrote after staff last opened the conversation. */
    public function scopeUnreadForStaff(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('support_messages as m')
            ->whereColumn('m.support_request_id', 'support_requests.id')->where('m.sender_type', SupportMessage::REQUESTER)
            ->where(fn ($w) => $w->whereNull('support_requests.staff_read_at')->orWhereColumn('m.created_at', '>', 'support_requests.staff_read_at')));
    }

    public function unreadForRequester(): int
    {
        return $this->messages()->whereIn('sender_type', [SupportMessage::STAFF, SupportMessage::SYSTEM])
            ->when($this->requester_read_at, fn ($q, $at) => $q->where('created_at', '>', $at))->count();
    }
}
