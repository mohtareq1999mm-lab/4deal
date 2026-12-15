<?php

namespace Modules\Ads\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the owner the ad was rejected, with the Admin's reason.
 */
class AdRejectedMail extends Mailable
{
    public function __construct(public string $adTitle, public string $reason, string $locale = 'ar', public ?string $packageName = null, public int $placesLeft = 0)
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.ad_rejected.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'ads::ad-rejected', with: ['adTitle' => $this->adTitle, 'reason' => $this->reason, 'packageName' => $this->packageName, 'placesLeft' => $this->placesLeft, 'locale' => $this->locale]);
    }
}
