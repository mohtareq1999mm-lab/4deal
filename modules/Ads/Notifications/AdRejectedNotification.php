<?php

namespace Modules\Ads\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Ads\Mail\AdRejectedMail;

/**
 * A pending ad was rejected. For a paid ad, `$package` (name by locale) and `$placesLeft` add where its place went and
 * that it may be resubmitted as a free ad (Epic 4 D29).
 */
class AdRejectedNotification extends AdNotification
{
    /**
     * @param  array<string, string>|null  $package
     */
    public function __construct(int $adId, string $adTitle, public string $reason, public ?array $package = null, public int $placesLeft = 0)
    {
        parent::__construct($adId, $adTitle);
    }

    protected function event(): string
    {
        return $this->package === null ? 'ad_rejected' : 'paid_ad_rejected';
    }

    protected function mailable(string $locale): Mailable
    {
        return new AdRejectedMail($this->adTitle, $this->reason, $locale, $this->package === null ? null : $this->localized($this->package, $locale), $this->placesLeft);
    }

    protected function params(): array
    {
        return parent::params() + ['reason' => $this->reason] + ($this->package === null ? [] : ['package' => $this->package, 'left' => $this->placesLeft]);
    }
}
