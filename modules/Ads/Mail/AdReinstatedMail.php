<?php

namespace Modules\Ads\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the owner the suspension was lifted.
 */
class AdReinstatedMail extends Mailable
{
    public function __construct(public string $adTitle, string $locale = 'ar')
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.ad_reinstated.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'ads::ad-reinstated', with: ['adTitle' => $this->adTitle, 'locale' => $this->locale]);
    }
}
