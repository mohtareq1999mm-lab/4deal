<?php

namespace Modules\Payments\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the user an Admin rejected their payment request, with the reason.
 */
class PaymentRejectedMail extends Mailable
{
    public function __construct(public string $packageName, public string $reason, string $locale = 'ar')
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.payment_rejected.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'payments::payment-rejected', with: ['packageName' => $this->packageName, 'reason' => $this->reason, 'locale' => $this->locale]);
    }
}
