<?php

namespace Modules\Ads\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Ads\Mail\AdExpiredMail;

/**
 * `ads:expire` expired the ad.
 */
class AdExpiredNotification extends AdNotification
{
    protected function event(): string
    {
        return 'ad_expired';
    }

    protected function mailable(string $locale): Mailable
    {
        return new AdExpiredMail($this->adTitle, $locale);
    }
}
