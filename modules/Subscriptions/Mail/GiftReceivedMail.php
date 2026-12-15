<?php

namespace Modules\Subscriptions\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the user an Admin gave them a package.
 */
class GiftReceivedMail extends Mailable
{
    public function __construct(public string $packageName, public string $startDate, public string $endDate, string $locale = 'ar')
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.subscription_gift_received.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'subscriptions::gift-received', with: ['packageName' => $this->packageName, 'startDate' => $this->startDate, 'endDate' => $this->endDate, 'locale' => $this->locale]);
    }
}
