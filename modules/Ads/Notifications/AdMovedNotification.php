<?php

namespace Modules\Ads\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Ads\Mail\AdMovedMail;

/**
 * The Admin moved one ad to another category.
 */
class AdMovedNotification extends AdNotification
{
    /**
     * @param  array<string, string>  $categoryNames  New category name by locale.
     */
    public function __construct(int $adId, string $adTitle, public array $categoryNames)
    {
        parent::__construct($adId, $adTitle);
    }

    protected function event(): string
    {
        return 'ad_moved';
    }

    protected function mailable(string $locale): Mailable
    {
        return new AdMovedMail($this->adTitle, $this->localized($this->categoryNames, $locale), $locale);
    }

    protected function params(string $locale): array
    {
        return parent::params($locale) + ['category' => $this->localized($this->categoryNames, $locale)];
    }
}
