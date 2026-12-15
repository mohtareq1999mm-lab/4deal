<?php

namespace Modules\Ads\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the owner the edit, replacement or correction (`$type`) of the ad was rejected, with the Admin's reason.
 */
class AdRevisionRejectedMail extends Mailable
{
    public function __construct(public string $adTitle, public string $reason, public string $type, string $locale = 'ar', public bool $suspensionFinal = false)
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.revision_rejected.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'ads::ad-revision-rejected', with: ['adTitle' => $this->adTitle, 'reason' => $this->reason, 'type' => $this->type, 'suspensionFinal' => $this->suspensionFinal, 'locale' => $this->locale]);
    }
}
