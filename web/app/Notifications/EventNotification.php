<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * In-app + push notification for everything that is not an appointment-lifecycle e-mail: payments, chat, video-call
 * events, consultation overruns, hospital operations. Wording is generic on purpose (no health details leave the
 * platform through FCM). `data['route']` is the in-app deep link the tap opens.
 */
class EventNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $kind  e.g. payment_success, chat_message, call_ended, consultation_overrun
     * @param  array<string, scalar|null>  $data  route, appointment_id, payment_id, conversation_id ...
     * @param  string|null  $tag  same tag = the newer push replaces the older one on the device (no duplicates)
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
        public readonly ?string $tag = null,
        public readonly bool $pushOnly = false,
        /** @var array{subject: string, lines: list<string>}|null  also send an e-mail (support replies and status changes) */
        public readonly ?array $mail = null,
    ) {
        $this->afterCommit();
    }

    /** @return list<string|class-string> */
    public function via(object $notifiable): array
    {
        // pushOnly (chat): a push nudges the app, which then reads the messages; no row per message in the inbox.
        $channels = $this->pushOnly ? [] : ['database'];

        if ($this->mail && config('doctorapp.mail_notifications_enabled') && filled($notifiable->email)) {
            $channels[] = 'mail';
        }

        if (config('doctorapp.fcm.enabled') && $notifiable->deviceTokens()->exists()) {
            $channels[] = FcmChannel::class;
        }

        return $channels;
    }

    public function toMail(User $notifiable): \Illuminate\Notifications\Messages\MailMessage
    {
        // Lines are user-written text: escaped so a message cannot inject Markdown links into the e-mail.
        $message = (new \Illuminate\Notifications\Messages\MailMessage)->subject($this->mail['subject'])->greeting('Hello '.AppointmentNotification::escapeMarkdown($notifiable->name).',');
        foreach ($this->mail['lines'] as $line) {
            $message->line(AppointmentNotification::escapeMarkdown($line));
        }

        return $message->salutation('— '.config('app.name'));
    }

    /** @return array<string, mixed> */
    public function toDatabase(User $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'title' => $this->title,
            'body' => $this->body,
            'appointment_id' => isset($this->data['appointment_id']) ? (int) $this->data['appointment_id'] : null,
            'route' => $this->data['route'] ?? null,
        ] + array_diff_key($this->data, ['route' => 1, 'appointment_id' => 1]);
    }

    /** @return array{title: string, body: string, data: array<string, string>, tag: ?string} */
    public function toFcm(User $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'data' => array_map('strval', array_filter(['kind' => $this->kind] + $this->data, fn ($v) => $v !== null)),
            'tag' => $this->tag,
        ];
    }
}
