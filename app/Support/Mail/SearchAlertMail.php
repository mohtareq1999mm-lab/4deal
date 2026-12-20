<?php

namespace App\Support\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Ops mail, English only (like the failed-job alert): search is down, back, or a test of the alert path.
 */
class SearchAlertMail extends Mailable
{
    /**
     * @param  'down'|'recovered'|'test'  $state
     */
    public function __construct(
        public string $state,
        public string $detail,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->state) {
            'down' => '[4Deal] Search is DOWN',
            'recovered' => '[4Deal] Search is back',
            default => '[4Deal] Search alert test',
        });
    }

    public function content(): Content
    {
        return new Content(view: 'emails.search-alert');
    }
}
