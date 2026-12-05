<?php

namespace Modules\Identity\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the owner that the password changed. Goes on the high queue; retried 3 times with backoff.
 */
class PasswordChangedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(string $locale = 'ar')
    {
        $this->locale($locale);
        $this->onQueue('high');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.password_changed.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'identity::password-changed', with: ['locale' => $this->locale]);
    }
}
