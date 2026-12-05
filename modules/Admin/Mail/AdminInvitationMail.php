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
        $body = e(__('admin::mail.invitation.body', ['minutes' => config('identity.codes.ttl_minutes')], $this->locale));
        $invitation = e(__('admin::mail.invitation.invitation', locale: $this->locale)).': '.e($this->invitation);
        $code = e(__('admin::mail.invitation.code', locale: $this->locale)).': <strong>'.e($this->code).'</strong>';
        $dir = $this->locale === 'ar' ? 'rtl' : 'ltr';

        return new Content(htmlString: "<div dir=\"$dir\"><p>$body</p><p>$invitation</p><p>$code</p></div>");
    }
}
