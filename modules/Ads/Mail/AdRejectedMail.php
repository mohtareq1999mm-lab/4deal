<?php

namespace Modules\Ads\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the owner the ad (or the edit of it) was rejected, with the Admin's reason. Queued after the rejection commits.
 */
class AdRejectedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public string $adTitle, public string $reason, string $locale = 'ar', public bool $suspensionFinal = false)
    {
        $this->locale($locale);
        $this->onQueue('default');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.ad_rejected.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'ads::ad-rejected', with: ['adTitle' => $this->adTitle, 'reason' => $this->reason, 'suspensionFinal' => $this->suspensionFinal, 'locale' => $this->locale]);
    }
}
