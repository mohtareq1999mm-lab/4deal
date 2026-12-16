<?php

namespace Modules\Ads\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the owner how many of their ads a batch move moved (one mail per owner per batch).
 */
class AdMoveSummaryMail extends Mailable
{
    public function __construct(public int $count, public string $categoryName, string $locale = 'ar')
    {
        $this->locale($locale);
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
