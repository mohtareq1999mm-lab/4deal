<?php

namespace Modules\Subscriptions\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the owner what happens to their stopped ads (E4-09). The text is `mail.<event>`; `$params` fills it.
 */
class SubscriptionAdsMail extends Mailable
{
    /**
     * @param  array<string, mixed>  $params  Package name already in the mail language.
     */
    public function __construct(public string $event, public array $params, string $locale = 'ar')
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __("mail.{$this->event}.subject", locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'subscriptions::ads-notice', with: ['body' => __("mail.{$this->event}.body", $this->params, $this->locale), 'locale' => $this->locale]);
    }
}
