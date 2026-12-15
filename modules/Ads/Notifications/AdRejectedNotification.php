<?php

namespace Modules\Ads\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Ads\Mail\AdRejectedMail;

/**
 * A pending ad was rejected.
 */
class AdRejectedNotification extends AdNotification
{
    public function __construct(int $adId, string $adTitle, public string $reason)
    {
        parent::__construct($adId, $adTitle);
    }

    protected function event(): string
    {
        return 'ad_rejected';
    }

    protected function mailable(string $locale): Mailable
    {
        return new AdRejectedMail($this->adTitle, $this->reason, $locale);
    }

    protected function params(): array
    {
        return parent::params() + ['reason' => $this->reason];
    }
}
