<?php

namespace Modules\Ads\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the owner the edit, replacement or correction (`$type`) of the ad was approved.
 */
class AdRevisionApprovedMail extends Mailable
{
    public function __construct(public string $adTitle, public string $type, string $locale = 'ar')
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.revision_approved.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'ads::ad-revision-approved', with: ['adTitle' => $this->adTitle, 'type' => $this->type, 'locale' => $this->locale]);
    }
}
