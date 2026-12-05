<?php

namespace Modules\Settings\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Alert to every Super Admin when payment method details change. Carries no payment details.
 */
class PaymentMethodsChangedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public string $actorName, string $locale = 'ar')
    {
        $this->locale($locale);
        $this->onQueue('default');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.payment_methods_changed.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'settings::payment-methods-changed', with: ['actorName' => $this->actorName, 'locale' => $this->locale]);
    }
}
