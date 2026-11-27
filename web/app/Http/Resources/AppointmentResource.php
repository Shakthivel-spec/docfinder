<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Services\BookingService;
use App\Services\SettingsService;
use App\Services\Video\VideoService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Appointment as seen by the requesting user. What is included depends on the viewer:
 *  - patients see the doctor, never clinical session notes;
 *  - doctors see the patient's name (not email/phone) and their own session notes;
 *  - admins see everything.
 */
class AppointmentResource extends JsonResource
{
    /** @return array{value: string, label: string} */
    private function lifecycle(): array
    {
        if ($this->status === \App\Enums\AppointmentStatus::InProgress && now()->gt($this->ends_at)) {
            return ['value' => 'overdue', 'label' => 'Duration expired'];
        }

        return ['value' => $this->status->value, 'label' => $this->status->label()];
    }

    public function toArray(Request $request): array
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $isDoctor = $viewer->id === $this->doctor_id;
        $isAdmin = $viewer->isAdmin();
        $settings = app(SettingsService::class);
        $bookings = app(BookingService::class);

        $local = $this->startsAtLocal();

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => ['value' => $this->status->value, 'label' => $this->status->label(), 'badge' => $this->status->badge()],
            // The one lifecycle label the apps show. `overdue` is derived (in progress and past its booked end); the stored
            // status stays in_progress, and the call has its own status under `join.session_status`.
            'lifecycle' => $this->lifecycle(),
            'overdue' => $this->status === \App\Enums\AppointmentStatus::InProgress && now()->gt($this->ends_at),
            'delay' => $this->delay_notified_at ? [
                'delayed' => true,
                'minutes' => $this->delay_minutes,
                'estimated_start_at' => $this->estimated_start_at?->utc()->toIso8601String(),
            ] : null,
            'payment_status' => ['value' => $this->payment_status->value, 'label' => $this->payment_status->label()],
            'mode' => ['value' => $this->mode->value, 'label' => $this->mode->label()],
            'starts_at' => $this->starts_at->utc()->toIso8601String(),
            'ends_at' => $this->ends_at->utc()->toIso8601String(),
            'timezone' => $settings->timezone(),
            'starts_at_local' => $local->format('Y-m-d H:i'),
            'ends_at_local' => $this->endsAtLocal()->format('Y-m-d H:i'),
            'duration_minutes' => $this->duration_minutes,
            'fee_amount' => $this->fee_amount,
            'currency' => $this->currency,
            'patient_note' => $this->patient_note,
            'outcome' => $this->outcome ? ['value' => $this->outcome->value, 'label' => $this->outcome->label()] : null,
            'session_note' => $this->when($isDoctor || $isAdmin, $this->session_note),
            'no_show_reason' => $this->when($isDoctor || $isAdmin, $this->no_show_reason),
            'cancellation_reason' => $this->cancellation_reason,
            'reschedule_count' => $this->reschedule_count,
            'time_override_count' => (int) $this->time_override_count,
            'patient_checked_in_at' => $this->patient_checked_in_at?->utc()->toIso8601String(),
            'doctor_checked_in_at' => $this->doctor_checked_in_at?->utc()->toIso8601String(),
            'rescheduled_from_id' => $this->rescheduled_from_id,
            'expires_at' => $this->expires_at?->utc()->toIso8601String(),
            'awaiting_payment' => $this->status === \App\Enums\AppointmentStatus::PendingPayment,
            'hospital' => $this->whenLoaded('hospital', fn () => $this->hospital ? ['id' => $this->hospital->id, 'name' => $this->hospital->name] : null),

            'doctor' => $this->whenLoaded('doctor', fn () => [
                'id' => $this->doctor->id,
                'name' => $this->doctor->doctorProfile?->displayName() ?? $this->doctor->name,
                'specialty' => $this->specialty?->name,
                'photo_url' => $this->doctor->photoUrl(),
            ]),
            'patient' => $this->when(($isDoctor || $isAdmin) && $this->relationLoaded('patient'), fn () => [
                'id' => $this->patient->id,
                'name' => $this->patient->name,
                'photo_url' => $this->patient->photoUrl(),
            ]),

            // Which actions the UI may offer. The endpoints re-check all of this on the server.
            'actions' => [
                'can_cancel' => $bookings->cancelBlocker($this->resource, $viewer) === null && ! $isAdmin,
                'cancel_blocked_reason' => $bookings->cancelBlocker($this->resource, $viewer)[1] ?? null,
                'can_reschedule' => $viewer->isPatient() && $bookings->rescheduleBlocker($this->resource, $viewer) === null,
                'reschedule_blocked_reason' => $viewer->isPatient() ? ($bookings->rescheduleBlocker($this->resource, $viewer)[1] ?? null) : null,
            ],
            'join' => $this->when($this->mode->usesVideoRoom() && ! $isAdmin, fn () => app(VideoService::class)->joinStatus($this->resource, $viewer)),

            // Opt-in (detail endpoints set the `with_timeline` request attribute) to avoid N+1 on lists.
            'timeline' => $this->when($request->attributes->get('with_timeline', false), fn () => $this->events->map(fn ($e) => [
                'event' => $e->event_type,
                'from' => $e->old_value,
                'to' => $e->new_value,
                'note' => $isAdmin ? $e->note : null,
                'at' => $e->created_at->utc()->toIso8601String(),
            ])->values()),
            'created_at' => $this->created_at->utc()->toIso8601String(),
        ];
    }
}
