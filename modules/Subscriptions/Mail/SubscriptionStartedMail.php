<?php

namespace Modules\Subscriptions\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the user their subscription started and when it ends.
 */
class SubscriptionStartedMail extends Mailable
{
    public function __construct(public string $packageName, public string $endDate, string $locale = 'ar')
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.subscription_started.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'subscriptions::subscription-started', with: ['packageName' => $this->packageName, 'endDate' => $this->endDate, 'locale' => $this->locale]);
    }
}
