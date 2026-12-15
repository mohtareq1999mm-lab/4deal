<?php

namespace Modules\Ads\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the owner the ad expired.
 */
class AdExpiredMail extends Mailable
{
    public function __construct(public string $adTitle, string $locale = 'ar')
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.ad_expired.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'ads::ad-expired', with: ['adTitle' => $this->adTitle, 'locale' => $this->locale]);
    }
}
