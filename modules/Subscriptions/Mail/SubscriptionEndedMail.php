<?php

namespace Modules\Subscriptions\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the user their subscription ended and its ads stopped.
 */
class SubscriptionEndedMail extends Mailable
{
    public function __construct(public string $packageName, string $locale = 'ar')
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.subscription_ended.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'subscriptions::subscription-ended', with: ['packageName' => $this->packageName, 'locale' => $this->locale]);
    }
}
