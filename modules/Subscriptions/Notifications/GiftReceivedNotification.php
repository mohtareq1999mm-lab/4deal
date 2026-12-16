<?php

namespace Modules\Subscriptions\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Notification\Notifications\AccountNotification;
use Modules\Subscriptions\Mail\GiftReceivedMail;

/**
 * An Admin gave the user a package. Same channels and queue rules as the Ads owner notifications (Epic 11).
 */
class GiftReceivedNotification extends AccountNotification
{
    /**
     * @param  array<string, string>  $packageName  Package name by locale.
     * @param  string  $startDate  Cairo date, Y-m-d.
     * @param  string  $endDate  Cairo date, Y-m-d.
     */
    public function __construct(public array $packageName, public string $startDate, public string $endDate)
    {
        parent::__construct();
    }

    protected function event(): string
    {
        return 'subscription_gift_received';
    }

    protected function mailable(string $locale): Mailable
    {
        return new GiftReceivedMail($this->localized($this->packageName, $locale), $this->startDate, $this->endDate, $locale);
    }

    protected function params(): array
    {
        return ['package' => $this->packageName, 'starts' => $this->startDate, 'ends' => $this->endDate];
    }
}
