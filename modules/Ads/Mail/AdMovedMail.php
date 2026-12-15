<?php

namespace Modules\Ads\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the owner one ad was moved to another category.
 */
class AdMovedMail extends Mailable
{
    public function __construct(public string $adTitle, public string $categoryName, string $locale = 'ar')
    {
        $this->locale($locale);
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
