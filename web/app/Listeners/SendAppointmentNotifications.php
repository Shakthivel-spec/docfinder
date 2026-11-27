<?php

namespace App\Listeners;

use App\Events\AppointmentBooked;
use App\Events\AppointmentCancelled;
use App\Events\AppointmentRescheduled;
use App\Events\AppointmentStatusChanged;
use App\Events\AppointmentTimeChanged;
use App\Models\Appointment;
use App\Models\User;
use App\Notifications\AppointmentNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Turns domain events into notifications for the other participants.
 * A notification failure must never undo or fail a booking, so everything is guarded.
 */
class SendAppointmentNotifications
{
    public function booked(AppointmentBooked $event): void
    {
        $this->notifyBoth($event->appointment, 'booked');
        $this->notifyHospital($event->appointment, 'admin_new_appointment', 'New appointment', 'A new appointment was booked.');
    }

    public function cancelled(AppointmentCancelled $event): void
    {
        // The cancelling party already knows; notify the rest (admin cancellations notify both).
        $this->notifyBoth($event->appointment, 'cancelled', except: $event->actor);
        $this->notifyHospital($event->appointment, 'admin_cancelled', 'Appointment cancelled', 'An appointment was cancelled.');
    }

    public function rescheduled(AppointmentRescheduled $event): void
    {
        $this->notifyBoth($event->appointment, 'rescheduled', except: $event->actor);
    }

    /** A Super Admin moved the appointment: BOTH participants are told (in-app, e-mail, push), whatever their own role. */
    public function timeChanged(AppointmentTimeChanged $event): void
    {
        $c = $event->change;
        $tz = app(\App\Services\SettingsService::class)->timezone();
        $was = \Carbon\CarbonImmutable::instance($c->old_starts_at)->setTimezone($tz)->format('D, j M Y, g:i A').' – '.\Carbon\CarbonImmutable::instance($c->old_ends_at)->setTimezone($tz)->format('g:i A T');
        $detail = "Previously: {$was}.\nNote from our support team: {$c->remarks}";

        $this->notifyBoth($event->appointment, 'time_changed', detail: $detail);
        $this->notifyHospital($event->appointment, 'admin_time_changed', 'Appointment time changed', 'An appointment was moved to a new time by a super admin.');
    }

    public function statusChanged(AppointmentStatusChanged $event): void
    {
        $this->notifyBoth($event->appointment, 'status_changed', except: $event->actor);
    }

    /** Operational news for the hospital's admins (those who may see appointments). */
    private function notifyHospital(Appointment $appointment, string $kind, string $title, string $body): void
    {
        try {
            $notifier = app(\App\Services\Notifier::class);
            $notifier->send($notifier->hospitalAdmins($appointment->hospital_id), $kind, $title, $body,
                ['route' => "/admin/appointments/{$appointment->id}", 'appointment_id' => $appointment->id], "{$kind}:{$appointment->id}");
        } catch (Throwable $e) {
            Log::warning('Hospital notification failed', ['appointment_id' => $appointment->id, 'error' => $e->getMessage()]);
        }
    }

    private function notifyBoth(Appointment $appointment, string $kind, ?User $except = null, ?string $detail = null): void
    {
        $appointment->loadMissing(['patient', 'doctor']);

        foreach ([$appointment->patient, $appointment->doctor] as $recipient) {
            if ($except && $recipient->is($except) && ! $except->isAdmin()) {
                continue;
            }

            try {
                $recipient->notify(new AppointmentNotification($kind, $appointment, $detail));
            } catch (Throwable $e) {
                Log::warning('Appointment notification failed', [
                    'kind' => $kind,
                    'appointment_id' => $appointment->id,
                    'recipient_id' => $recipient->id,
                    'error' => $e->getMessage(), // no personal data
                ]);
            }
        }
    }
}
