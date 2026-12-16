<?php

namespace Modules\Subscriptions\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Notification\Notifications\AccountNotification;
use Modules\Subscriptions\Mail\SubscriptionEndingMail;

/**
 * A running subscription ends in 7 days or in 1 day. The tick sends each once through `ReminderService`.
 */
class SubscriptionEndingNotification extends AccountNotification
{
    /**
     * @param  array<string, string>  $packageName  Package name by locale.
     * @param  string  $endDate  Cairo date, Y-m-d.
     * @param  int  $days  7 or 1.
     */
    public function __construct(public array $packageName, public string $endDate, public int $days)
    {
        parent::__construct();
    }

    protected function event(): string
    {
        return 'subscription_ending';
    }

    protected function mailable(string $locale): Mailable
    {
        return new SubscriptionEndingMail($this->localized($this->packageName, $locale), $this->endDate, $this->days, $locale);
    }

    protected function params(): array
    {
        return ['package' => $this->packageName, 'ends' => $this->endDate, 'days' => $this->days];
    }
}
