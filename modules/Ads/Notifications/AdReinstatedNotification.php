<?php

namespace Modules\Ads\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Ads\Mail\AdReinstatedMail;

/**
 * The suspension of the ad was lifted.
 */
class AdReinstatedNotification extends AdNotification
{
    protected function event(): string
    {
        return 'ad_reinstated';
    }

    protected function mailable(string $locale): Mailable
    {
        return new AdReinstatedMail($this->adTitle, $locale);
    }
}
