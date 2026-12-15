<?php

namespace Modules\Ads\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Ads\Mail\AdRejectedMail;

/**
 * The ad or one of its revisions was rejected. `$suspensionFinal` is set when this was the third rejected correction.
 */
class AdRejectedNotification extends AdNotification
{
    public function __construct(int $adId, string $adTitle, public string $reason, public bool $suspensionFinal = false)
    {
        parent::__construct($adId, $adTitle);
    }

    protected function event(): string
    {
        return $this->suspensionFinal ? 'ad_rejected_final' : 'ad_rejected';
    }

    protected function mailable(string $locale): Mailable
    {
        return new AdRejectedMail($this->adTitle, $this->reason, $locale, $this->suspensionFinal);
    }

    protected function params(string $locale): array
    {
        return parent::params($locale) + ['reason' => $this->reason];
    }
}
