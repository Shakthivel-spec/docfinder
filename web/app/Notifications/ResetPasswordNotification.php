<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The "choose a new password" e-mail: a clear button with the link, how long it lasts, and what to do if it was not asked for.
 * The link opens the website's reset page (works in any browser, also on the phone); the app lets people paste the same link.
 */
class ResetPasswordNotification extends ResetPassword
{
    protected function buildMailMessage($url): MailMessage
    {
        $app = config('app.name');
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject("Reset your {$app} password")
            ->greeting('Hello,')
            ->line("We received a request to reset the password of your {$app} account. Use the button below to choose a new one.")
            ->action('Reset password', $url)
            ->line("This link works once and expires in {$minutes} minutes.")
            ->line('If the button does not open, copy this link into your browser or paste it into the app (Sign in > Forgot password > "I have the link from the email"): '.$url)
            ->line('If you did not ask for this, ignore this e-mail: your password stays as it is.')
            ->salutation('— '.$app);
    }
}
