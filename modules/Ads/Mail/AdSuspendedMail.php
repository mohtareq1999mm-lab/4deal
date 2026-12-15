<?php

namespace Modules\Ads\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the owner the ad was suspended, with the Admin's reason and the mode (`correction` or `final`). Queued after the suspension commits.
 */
class AdSuspendedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public string $adTitle, public string $reason, public string $mode, string $locale = 'ar')
    {
        $this->locale($locale);
        $this->onQueue('default');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.ad_suspended.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'ads::ad-suspended', with: ['adTitle' => $this->adTitle, 'reason' => $this->reason, 'mode' => $this->mode, 'locale' => $this->locale]);
    }
}
