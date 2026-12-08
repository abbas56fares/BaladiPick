<?php

namespace App\Mail;

use App\Models\PendingRegistration;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The six-digit code that turns a pending registration into an account.
 *
 * Sent synchronously rather than queued: there is no worker guaranteed to be
 * running, and someone staring at the "enter your code" screen should not be
 * waiting on one.
 */
class RegistrationCode extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly PendingRegistration $registration,
        public readonly string $code,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->code.' is your BaladiPick confirmation code',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.registration-code',
            text: 'emails.registration-code-text',
        );
    }
}
