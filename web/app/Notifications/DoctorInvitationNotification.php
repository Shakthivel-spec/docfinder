<?php

namespace App\Notifications;

use App\Enums\Role;
use App\Services\DoctorAccountService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent when an administrator creates (or re-invites) a doctor or a patient. The link is a signed,
 * expiring URL to a set-password screen: no password is ever emailed. After activating, the person
 * signs in on the mobile app.
 */
class DoctorInvitationNotification extends Notification
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hours = (int) config('doctorapp.invitation_ttl_hours');

        $url = app(DoctorAccountService::class)->invitationUrl($notifiable);
        $kind = $notifiable->role === Role::Doctor ? 'doctor' : 'patient';

        return (new MailMessage)
            ->subject('You have been invited to '.config('app.name'))
            ->greeting("Welcome, {$notifiable->name}")
            ->line("An administrator created a {$kind} account for you. Set your password to activate it, then sign in on the ".config('app.name').' mobile app.')
            ->line('**Your sign-in email:** '.AppointmentNotification::escapeMarkdown((string) $notifiable->email))
            ->action('Set your password', $url)
            ->line("This link expires in {$hours} hours and can be used once. Only the most recent invitation email works.")
            ->line('If you were not expecting this invitation, you can ignore this email.');
    }
}
