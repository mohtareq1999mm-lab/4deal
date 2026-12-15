<?php

namespace Modules\Ads\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the owner how many of their ads a batch move moved (one mail per owner per batch).
 */
class AdMoveSummaryMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public int $count, public string $categoryName, string $locale = 'ar')
    {
        $this->locale($locale);
        $this->onQueue('default');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.ad_move_summary.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'ads::ad-move-summary', with: ['count' => $this->count, 'categoryName' => $this->categoryName, 'locale' => $this->locale]);
    }
}
