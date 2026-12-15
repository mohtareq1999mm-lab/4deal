<?php

namespace Modules\Admin\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Carries the invitation id and the one-time code. Goes on the high queue; retried 3 times with backoff.
 */
class AdminInvitationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public string $invitation, public string $code, string $locale = 'ar')
    {
        $this->locale($locale);
        $this->onQueue('high');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('admin::mail.invitation.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'admin::invitation', with: ['locale' => $this->locale]);
    }
}
