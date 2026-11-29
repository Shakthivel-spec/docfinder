<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Notifications\Channels\FcmChannel;
use App\Services\SettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One notification class for every appointment message; `kind` selects the wording.
 * Push and in-app text name the other party, the date, the start-end time (always in the platform timezone, IST by
 * default, for everyone) and the consultation type. It never carries reasons, notes or health details.
 *
 * The e-mail is the template text plus a fixed details block built from the appointment record itself, so what the
 * e-mail says can never drift from the booking (an administrator editing a template cannot remove those facts).
 */
class AppointmentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const KINDS = [
        'booked', 'cancelled', 'rescheduled', 'status_changed', 'time_changed',
        'reminder_30m', 'reminder_10m', 'reminder_start',
        // No longer sent; kept so notifications already stored under these kinds still render.
        'reminder_24h', 'reminder_1h', 'reminder_join',
    ];

    public function __construct(
        public readonly string $kind,
        public readonly Appointment $appointment,
        public readonly ?string $detail = null,
    ) {
        $this->afterCommit();
    }

    /** @return list<string|class-string> */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        // Reminders go out by e-mail too (the client asked for it: a push alone is missed by anyone whose phone is off or
        // whose notifications are muted). `NOTIFY_REMINDER_MAIL=false` switches reminder e-mails off without touching the rest.
        if (config('doctorapp.mail_notifications_enabled') && filled($notifiable->email)
            && (! $this->isReminder() || config('doctorapp.reminder_mail_enabled'))) {
            $channels[] = 'mail';
        }

        if (config('doctorapp.fcm.enabled') && $notifiable->deviceTokens()->exists()) {
            $channels[] = FcmChannel::class;
        }

        return $channels;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $template = $this->template();
        $vars = $this->variables($notifiable);

        // The subject is plain text. The body and greeting are rendered as Markdown, so names (user input) are
        // escaped there: a patient called "[Verify your account](https://evil.example)" must not become a link.
        $subject = NotificationTemplate::render($template['subject'], $vars);
        $escaped = array_map(self::escapeMarkdown(...), $vars);
        $body = NotificationTemplate::render($template['body'], $escaped);

        $mail = (new MailMessage)->subject($subject)->greeting('Hello '.self::escapeMarkdown($notifiable->name).',');

        foreach (preg_split('/\R{2,}/', trim($body)) as $paragraph) {
            $mail->line($paragraph);
        }

        // The facts, straight from the appointment record.
        $e = $escaped;
        $mail->line("**Patient:** {$e['patient_name']}  \n**Doctor:** {$e['doctor_name']}  \n**Date:** {$e['date']}  \n**Time:** {$e['start_time']} – {$e['end_time']} {$e['tz']}  \n**Consultation type:** {$e['mode_label']}  \n**Reference:** {$e['reference']}  \n**Status:** {$e['status']}");

        // What the time was before and the support team's note (the notification carries them as plain, escaped text).
        if ($this->kind === 'time_changed' && filled($this->detail)) {
            $mail->line(self::escapeMarkdown($this->detail));
        }

        if (in_array($this->kind, ['booked', 'rescheduled', 'time_changed'], true) && $this->opensRoom()) {
            $mail->line("**How to join:** open the Doctor Around app, go to Appointments and tap *Join consultation*. The room opens {$e['join_minutes']} minutes before the start ({$e['opens_at']} {$e['tz']}) and closes at {$e['closes_at']} {$e['tz']}. Allow camera and microphone access when asked.");
        }

        return $mail->action('Get the Doctor Around app', $this->url())
            ->salutation('— '.config('app.name'));
    }

    /** Backslash-escapes Markdown metacharacters (and HTML angle brackets) in untrusted text. */
    public static function escapeMarkdown(string $text): string
    {
        return preg_replace('/([\\\\`*_\[\]()<>~])/', '\\\\$1', $text);
    }

    /** Stored in the in-app notification centre. */
    public function toDatabase(User $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'appointment_id' => $this->appointment->id,
            'route' => $this->route($notifiable),
            'title' => $this->pushTitle($notifiable),
            'body' => $this->pushBody($notifiable),
        ];
    }

    /** @return array{title: string, body: string, data: array<string, string>} */
    public function toFcm(User $notifiable): array
    {
        return [
            'title' => $this->pushTitle($notifiable),
            'body' => $this->pushBody($notifiable),
            'data' => [
                'kind' => $this->kind,
                'appointment_id' => (string) $this->appointment->id,
                'route' => $this->route($notifiable),
                // The start-time reminder is the "Join Consultation" notification: tapping it opens the room.
                'action' => $this->kind === 'reminder_start' && $this->opensRoom() ? 'join' : 'open',
            ],
            // The same appointment + kind replaces itself on the device instead of stacking duplicates.
            'tag' => $this->kind.'-'.$this->appointment->id,
        ];
    }

    // ---------------------------------------------------------------------

    public function isReminder(): bool
    {
        return str_starts_with($this->kind, 'reminder_');
    }

    /** Where a tap goes: the video room for the start reminder, the appointment details otherwise. */
    public function route(User $notifiable): string
    {
        if ($this->kind === 'reminder_start' && $this->opensRoom() && ! $notifiable->isAdmin()) {
            return '/room/'.$this->appointment->id;
        }

        return app(\App\Services\Notifier::class)->appointmentRoute($this->appointment, $notifiable);
    }

    private function opensRoom(): bool
    {
        return $this->appointment->mode->usesVideoRoom();
    }

    public function pushTitle(?User $notifiable = null): string
    {
        $forDoctor = $notifiable && $notifiable->id === $this->appointment->doctor_id;

        return match ($this->kind) {
            'booked' => $forDoctor ? 'New appointment booked' : 'Appointment confirmed',
            'cancelled' => 'Appointment cancelled',
            'rescheduled' => 'Appointment rescheduled',
            'time_changed' => 'Appointment time changed',
            'status_changed' => 'Appointment updated',
            'reminder_30m' => 'Appointment in 30 minutes',
            'reminder_10m' => 'Appointment in 10 minutes',
            'reminder_start' => $this->opensRoom() ? 'Join your consultation now' : 'Your appointment is starting',
            'reminder_24h', 'reminder_1h' => 'Appointment reminder',
            'reminder_join' => 'Your consultation is about to start',
            default => 'Appointment update',
        };
    }

    public function pushBody(User $notifiable): string
    {
        $with = $this->withParty($notifiable);
        $slot = $this->slot();
        $mode = $this->modeLabel();

        return match ($this->kind) {
            'booked' => $notifiable->id === $this->appointment->doctor_id
                ? "{$this->patientName()} booked a {$mode} with you: {$slot}."
                : "Your {$mode} {$with} is confirmed: {$slot}.",
            'cancelled' => "The {$mode} {$with} on {$slot} was cancelled.",
            'rescheduled' => "Your {$mode} {$with} was moved to {$slot}.",
            'time_changed' => "Support changed the time of your {$mode} {$with}. New time: {$slot}.",
            'status_changed' => "Your {$mode} {$with} on {$slot} is now {$this->appointment->status->label()}.",
            'reminder_30m' => "Your {$mode} {$with} starts at {$this->startTime()} {$this->tz()}.",
            'reminder_10m' => $this->opensRoom()
                ? "Your {$mode} {$with} starts at {$this->startTime()} {$this->tz()}. The room is open: you can join now."
                : "Your {$mode} {$with} starts at {$this->startTime()} {$this->tz()}.",
            'reminder_start' => $this->opensRoom()
                ? "Your {$mode} {$with} is starting now ({$slot}). Tap to join."
                : "Your {$mode} {$with} is starting now ({$slot}).",
            'reminder_24h' => "You have an appointment {$with} tomorrow: {$slot}.",
            'reminder_1h' => "Your appointment {$with} starts at {$this->startTime()} {$this->tz()}.",
            'reminder_join' => 'You can join your consultation now.',
            default => "Update for your appointment {$with} on {$slot}.",
        };
    }

    /** Admin-edited template when present and active, otherwise the built-in default. */
    private function template(): array
    {
        $stored = NotificationTemplate::query()->where('key', $this->kind)->where('is_active', true)->first();

        return $stored
            ? ['subject' => $stored->subject, 'body' => $stored->body]
            : self::defaultTemplates()[$this->kind] ?? ['subject' => 'Appointment update', 'body' => 'Your appointment {reference} was updated.'];
    }

    /** @return array<string, array{subject: string, body: string}> */
    public static function defaultTemplates(): array
    {
        return [
            'booked' => [
                'subject' => 'Appointment confirmed — {reference}',
                'body' => "Your {mode} appointment with {other_party} is confirmed for {when}.\n\nReference: {reference}. You can join from the appointment page {join_minutes} minutes before the start time.",
            ],
            'cancelled' => [
                'subject' => 'Appointment cancelled — {reference}',
                'body' => "The appointment with {other_party} on {when} has been cancelled.\n\nReference: {reference}.",
            ],
            'rescheduled' => [
                'subject' => 'Appointment rescheduled — {reference}',
                'body' => "Your appointment with {other_party} has been moved to {when}.\n\nReference: {reference}.",
            ],
            'time_changed' => [
                'subject' => 'Appointment time changed — {reference}',
                'body' => "The time of your appointment with {other_party} was changed by our support team.

New time: {when}.

Reference: {reference}.",
            ],
            'status_changed' => [
                'subject' => 'Appointment updated — {reference}',
                'body' => "The status of your appointment with {other_party} on {when} is now {status}.\n\nReference: {reference}.",
            ],
            'reminder_30m' => [
                'subject' => 'Reminder: appointment in 30 minutes — {reference}',
                'body' => 'Your appointment with {other_party} starts at {when}.',
            ],
            'reminder_10m' => [
                'subject' => 'Reminder: appointment in 10 minutes — {reference}',
                'body' => 'Your appointment with {other_party} starts at {when}. The room is open: you can join now.',
            ],
            'reminder_start' => [
                'subject' => 'Your consultation is starting — {reference}',
                'body' => 'Your consultation with {other_party} starts now ({when}). Open the appointment to join the video room.',
            ],
            'reminder_24h' => [
                'subject' => 'Reminder: appointment tomorrow — {reference}',
                'body' => 'This is a reminder of your appointment with {other_party} on {when}.',
            ],
            'reminder_1h' => [
                'subject' => 'Reminder: appointment in 1 hour — {reference}',
                'body' => 'Your appointment with {other_party} starts at {when}.',
            ],
            'reminder_join' => [
                'subject' => 'Your consultation is about to start — {reference}',
                'body' => 'Your consultation with {other_party} starts at {when}. Open the appointment to join the video room.',
            ],
        ];
    }

    /** @return array<string, string> */
    private function variables(User $notifiable): array
    {
        $a = $this->appointment->loadMissing(['doctor.doctorProfile', 'patient']);
        $forDoctor = $notifiable->id === $a->doctor_id;
        $settings = app(SettingsService::class);

        return [
            'recipient_name' => $notifiable->name,
            'other_party' => $forDoctor ? $a->patient->name : $this->doctorName(),
            'patient_name' => $a->patient->name,
            'doctor_name' => $this->doctorName(),
            'when' => $this->slot(),
            'date' => $a->startsAtLocal()->format('D, j M Y'),
            'start_time' => $this->startTime(),
            'end_time' => $a->endsAtLocal()->format('g:i A'),
            'opens_at' => $a->startsAtLocal()->subMinutes($settings->int('join_minutes_before'))->format('g:i A'),
            'closes_at' => $a->endsAtLocal()->addMinutes($settings->int('join_grace_minutes'))->format('g:i A'),
            'tz' => $this->tz(),
            'mode' => strtolower($a->mode->label()),
            'mode_label' => $a->mode->label(),
            'reference' => $a->reference,
            'status' => $a->status->label(),
            'join_minutes' => (string) $settings->int('join_minutes_before'),
        ];
    }

    private function patientName(): string
    {
        return $this->appointment->loadMissing('patient')->patient->name;
    }

    private function doctorName(): string
    {
        $a = $this->appointment->loadMissing('doctor.doctorProfile');

        return $a->doctor->doctorProfile?->displayName() ?? $a->doctor->name;
    }

    /** "with Dr. Asha Rao" / "with Priya Sharma": the other participant, from this recipient's side. */
    private function withParty(User $notifiable): string
    {
        return 'with '.($notifiable->id === $this->appointment->doctor_id ? $this->patientName() : $this->doctorName());
    }

    private function modeLabel(): string
    {
        return strtolower($this->appointment->mode->label());
    }

    private function tz(): string
    {
        return $this->appointment->startsAtLocal()->format('T');
    }

    private function startTime(): string
    {
        return $this->appointment->startsAtLocal()->format('g:i A');
    }

    /**
     * "Sat, 14 Nov 2026, 10:00 PM – 10:30 PM IST". ALWAYS the platform timezone (IST by default), the same for the
     * patient, the doctor, the e-mail and the app, so nobody sees two different times for one appointment.
     */
    private function slot(): string
    {
        $a = $this->appointment;

        return $a->startsAtLocal()->format('D, j M Y, g:i A').' – '.$a->endsAtLocal()->format('g:i A T');
    }

    /** The e-mail links to the download page, which has the Play Store / APK / App Store links. */
    private function url(): string
    {
        return route('download');
    }
}
