<?php

namespace Modules\Ads\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Ads\Mail\AdSuspendedMail;

/**
 * The Admin suspended the ad (`mode` is `correction` or `final`).
 */
class AdSuspendedNotification extends AdNotification
{
    public function __construct(int $adId, string $adTitle, public string $reason, public string $mode)
    {
        parent::__construct($adId, $adTitle);
    }

    protected function event(): string
    {
        return 'ad_suspended';
    }

    protected function mailable(string $locale): Mailable
    {
        return new AdSuspendedMail($this->adTitle, $this->reason, $this->mode, $locale);
    }

    protected function params(string $locale): array
    {
        return parent::params($locale) + ['reason' => $this->reason, 'mode' => __('mail.ad_suspended.mode_'.$this->mode, [], $locale)];
    }
}
