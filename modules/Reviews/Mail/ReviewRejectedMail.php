<?php

namespace Modules\Reviews\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the reviewer their review was rejected, with the Admin's reason (Epic 9 D8).
 */
class ReviewRejectedMail extends Mailable
{
    public function __construct(public string $adTitle, public string $reason, string $locale = 'ar')
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.review_rejected.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'reviews::review-rejected', with: ['adTitle' => $this->adTitle, 'reason' => $this->reason, 'locale' => $this->locale]);
    }
}
