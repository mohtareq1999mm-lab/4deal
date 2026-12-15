<?php

namespace Modules\Subscriptions\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the user their subscription ends in 7 days or in 1 day.
 */
class SubscriptionEndingMail extends Mailable
{
    public function __construct(public string $packageName, public string $endDate, public int $days, string $locale = 'ar')
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.subscription_ending.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'subscriptions::subscription-ending', with: ['packageName' => $this->packageName, 'endDate' => $this->endDate, 'days' => $this->days, 'locale' => $this->locale]);
    }
}
