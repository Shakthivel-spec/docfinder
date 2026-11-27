<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\Fcm\FcmClient;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * Firebase Cloud Messaging channel. Enabled only when FCM_ENABLED=true and credentials exist.
 * Delivery errors are reported through NotificationFailed (and so land in notification_logs)
 * instead of failing the other channels of the same notification.
 */
class FcmChannel
{
    public function __construct(private readonly FcmClient $fcm) {}

    public function send(User $notifiable, Notification $notification): void
    {
        $payload = $notification->toFcm($notifiable);

        foreach ($notifiable->deviceTokens as $device) {
            try {
                $accepted = $this->fcm->send($device->token, $payload['title'], $payload['body'], $payload['data'] ?? [], $payload['tag'] ?? null);

                if (! $accepted) {
                    // Token is no longer registered with FCM; stop sending to it.
                    $device->delete();
                }
            } catch (Throwable $e) {
                Event::dispatch(new NotificationFailed($notifiable, $notification, 'fcm', ['message' => $e->getMessage()]));
            }
        }
    }
}
