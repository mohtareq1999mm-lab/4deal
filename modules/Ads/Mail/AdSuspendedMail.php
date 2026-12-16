<?php

namespace Modules\Ads\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the owner the ad was suspended, with the Admin's reason and the mode (`correction` or `final`).
 */
class AdSuspendedMail extends Mailable
{
    public function __construct(public string $adTitle, public string $reason, public string $mode, string $locale = 'ar')
    {
        $this->locale($locale);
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
