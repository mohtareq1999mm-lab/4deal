<?php

namespace Modules\Identity\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Carries a one-time code. Goes on the high queue; retried 3 times with backoff.
 */
class VerificationCodeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public string $code, string $locale = 'ar')
    {
        $this->locale($locale);
        $this->onQueue('high');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.verification_code.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'identity::verification-code', with: ['code' => $this->code, 'locale' => $this->locale]);
    }
}
