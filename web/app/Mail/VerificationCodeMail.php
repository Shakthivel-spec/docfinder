<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** "Your Doctor Around verification code". The code is the only secret in it. */
class VerificationCodeMail extends Mailable
{
    public function __construct(
        public readonly string $code,
        public readonly string $purpose,
        public readonly string $recipientName,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: config('app.name').' verification code: '.$this->code);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.verification-code', with: [
            'what' => $this->purpose === 'booking' ? 'confirm your booking request' : 'verify your email address',
        ]);
    }
}
