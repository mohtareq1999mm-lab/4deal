<?php

namespace Modules\Reviews\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Notification\Notifications\AccountNotification;
use Modules\Reviews\Mail\ReviewRejectedMail;

/**
 * An Admin rejected the user's review: the ad and the reason that says what to change (Epic 9 D8). Approval sends nothing.
 */
class ReviewRejectedNotification extends AccountNotification
{
    public function __construct(public ?int $adId, public string $adTitle, public string $reason)
    {
        parent::__construct();
    }

    protected function event(): string
    {
        return 'review_rejected';
    }

    protected function mailable(string $locale): Mailable
    {
        return new ReviewRejectedMail($this->adTitle, $this->reason, $locale);
    }

    protected function params(): array
    {
        return ['ad_id' => $this->adId, 'title' => $this->adTitle, 'reason' => $this->reason];
    }
}
