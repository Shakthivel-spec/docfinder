<?php

namespace App\Notifications;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The "your account is ready" e-mail: who you sign in as, where to sign in, and how to get back in.
 *
 * It never contains a password. A password in an e-mail sits in the inbox (and in backups and forwards) for years, so the
 * account holder either chose their own password (self sign-up) or is handed a one-time link to choose it (an account an
 * administrator created). Forgetting it is handled by the reset link, which this e-mail points to.
 */
class AccountWelcomeNotification extends Notification
{
    use Queueable;

    /**
     * @param  string|null  $setPasswordUrl  set for accounts an administrator created: a link to choose the password
     */
    public function __construct(private readonly ?string $setPasswordUrl = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return filled($notifiable->email) && config('doctorapp.mail_notifications_enabled') ? ['mail'] : [];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $app = config('app.name');
        $isAdmin = $notifiable->role === Role::Admin;
        $signIn = $isAdmin ? route('admin.login') : route('patient.login');
        $mail = (new MailMessage)->subject("Welcome to {$app}: your account is ready")->greeting('Welcome, '.AppointmentNotification::escapeMarkdown($notifiable->name));

        $mail->line($isAdmin
            ? "An administrator created a {$app} console account for you."
            : "Your {$app} account has been created.");
        $mail->line('**Your sign-in email:** '.AppointmentNotification::escapeMarkdown((string) $notifiable->email));

        if ($this->setPasswordUrl) {
            $mail->line('For your security we do not send passwords by e-mail. Choose your own password with the button below, then sign in.')
                ->action('Choose your password', $this->setPasswordUrl)
                ->line('The link works once and expires in '.(int) config('auth.passwords.users.expire').' minutes. If it has expired, open the sign-in page and use "Forgot password" to get a new one.')
                ->line("Sign in page: {$signIn}");
        } else {
            $mail->line('You chose your password when you signed up. For your security we never send it by e-mail.')
                ->action('Sign in', $signIn)
                ->line('Forgot it? Use "Forgot password" on the sign-in page and we will e-mail you a link to choose a new one: '.route('password.request'))
                ->line('You can also sign in on the '.$app.' mobile app with the same email and password.');
        }

        return $mail->line('If you did not expect this e-mail, you can ignore it.')->salutation('— '.$app);
    }
}
