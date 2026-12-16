<?php

namespace Modules\Payments\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the user their payment was confirmed, with the invoice PDF attached.
 */
class PaymentConfirmedMail extends Mailable
{
    public function __construct(public string $packageName, public int $total, public string $number, public string $pdfPath, string $locale = 'ar')
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.payment_confirmed.subject', locale: $this->locale));
    }

    public function content(): Content
    {
        return new Content(view: 'payments::payment-confirmed', with: ['packageName' => $this->packageName, 'total' => $this->total, 'number' => $this->number, 'locale' => $this->locale]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [Attachment::fromStorageDisk('private', $this->pdfPath)->as($this->number.'.pdf')->withMime('application/pdf')];
    }
}
