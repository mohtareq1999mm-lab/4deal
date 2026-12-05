<?php

namespace Modules\Identity\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Security notice after an account change. $notice is a key under mail.account_notice
 * (password_changed, email_changed). Carries no secrets. Goes on the high queue.
 */
class AccountNoticeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public string $notice, string $locale = 'ar')
    {
        $this->locale($locale);
        $this->onQueue('high');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __("mail.account_notice.{$this->notice}.subject", locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'identity::account-notice', with: ['notice' => $this->notice, 'locale' => $this->locale]);
    }
}
