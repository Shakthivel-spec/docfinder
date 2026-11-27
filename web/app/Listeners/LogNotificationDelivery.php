<?php

namespace App\Listeners;

use App\Models\NotificationLog;
use App\Models\User;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;

/** Records every delivery attempt (per channel) for the admin delivery log. */
class LogNotificationDelivery
{
    public function sent(NotificationSent $event): void
    {
        $this->write($event->notifiable, $event->notification, $event->channel, 'sent');
    }

    public function failed(NotificationFailed $event): void
    {
        $error = $event->data['message'] ?? ($event->data['exception'] ?? 'Delivery failed');

        $this->write($event->notifiable, $event->notification, $event->channel, 'failed', mb_substr((string) $error, 0, 500));
    }

    private function write(mixed $notifiable, object $notification, string $channel, string $status, ?string $error = null): void
    {
        $channel = class_basename($channel) === 'FcmChannel' ? 'fcm' : $channel;
        $kind = property_exists($notification, 'kind') ? $notification->kind : null;

        NotificationLog::create([
            'user_id' => $notifiable instanceof User ? $notifiable->id : null,
            // Appointment notifications: lets the admin see, per appointment, what was delivered on which channel.
            'appointment_id' => property_exists($notification, 'appointment') ? ($notification->appointment->id ?? null) : null,
            'notification' => $kind ? class_basename($notification).':'.$kind : class_basename($notification),
            'channel' => $channel,
            'status' => $status,
            'error' => $error,
        ]);
    }
}
