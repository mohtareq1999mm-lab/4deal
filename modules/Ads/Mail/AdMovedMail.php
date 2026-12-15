<?php

namespace Modules\Ads\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the owner one ad was moved to another category. Queued after the move commits.
 */
class AdMovedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public string $adTitle, public string $categoryName, string $locale = 'ar')
    {
        $this->locale($locale);
        $this->onQueue('default');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.ad_moved.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'ads::ad-moved', with: ['adTitle' => $this->adTitle, 'categoryName' => $this->categoryName, 'locale' => $this->locale]);
    }
}
