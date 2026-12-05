<?php

namespace App\Support\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class FailedJobAlertMail extends Mailable
{
    public function __construct(
        public string $jobName,
        public string $errorMessage,
        public int $failureCount,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "[4Deal] {$this->failureCount} failed job(s)");
    }

    public function content(): Content
    {
        return new Content(htmlString: e("Failed jobs since the last alert: {$this->failureCount}. Latest: {$this->jobName}: {$this->errorMessage}"));
    }
}
