<?php

namespace Modules\Ads\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Ads\Mail\AdRevisionApprovedMail;

/**
 * The edit, replacement or correction of an ad was approved. The ad stays live (or, for a correction, goes back live).
 */
class AdRevisionApprovedNotification extends AdNotification
{
    /**
     * @param  string  $type  `edit`, `replace` or `correction`
     */
    public function __construct(int $adId, string $adTitle, public string $type)
    {
        parent::__construct($adId, $adTitle);
    }

    protected function event(): string
    {
        return 'revision_approved';
    }

    protected function mailable(string $locale): Mailable
    {
        return new AdRevisionApprovedMail($this->adTitle, $this->type, $locale);
    }

    protected function params(): array
    {
        return parent::params() + ['type' => $this->type];
    }
}
