<?php

namespace Modules\Ads\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Ads\Mail\AdApprovedMail;

/**
 * The ad, or its edit, replacement or correction, was approved.
 */
class AdApprovedNotification extends AdNotification
{
    protected function event(): string
    {
        return 'ad_approved';
    }

    protected function mailable(string $locale): Mailable
    {
        return new AdApprovedMail($this->adTitle, $locale);
    }
}
