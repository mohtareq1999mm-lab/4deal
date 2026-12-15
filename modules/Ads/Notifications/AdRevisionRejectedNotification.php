<?php

namespace Modules\Ads\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Ads\Mail\AdRevisionRejectedMail;

/**
 * The edit, replacement or correction of an ad was rejected; the ad keeps its status. `$suspensionFinal` is set when
 * this was the third rejected correction.
 */
class AdRevisionRejectedNotification extends AdNotification
{
    /**
     * @param  string  $type  `edit`, `replace` or `correction`
     */
    public function __construct(int $adId, string $adTitle, public string $reason, public string $type, public bool $suspensionFinal = false)
    {
        parent::__construct($adId, $adTitle);
    }

    protected function event(): string
    {
        return 'revision_rejected';
    }

    protected function mailable(string $locale): Mailable
    {
        return new AdRevisionRejectedMail($this->adTitle, $this->reason, $this->type, $locale, $this->suspensionFinal);
    }

    protected function params(): array
    {
        return parent::params() + ['reason' => $this->reason, 'type' => $this->type, 'final' => $this->suspensionFinal];
    }
}
