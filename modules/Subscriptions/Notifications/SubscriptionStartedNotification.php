<?php

namespace Modules\Subscriptions\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Notification\Notifications\AccountNotification;
use Modules\Subscriptions\Mail\SubscriptionStartedMail;

/**
 * A purchased subscription started. The start tick (#66) sends it.
 */
class SubscriptionStartedNotification extends AccountNotification
{
    /**
     * @param  array<string, string>  $packageName  Package name by locale.
     * @param  string  $endDate  Cairo date, Y-m-d.
     */
    public function __construct(public array $packageName, public string $endDate)
    {
        parent::__construct();
    }

    protected function event(): string
    {
        return 'subscription_started';
    }

    protected function mailable(string $locale): Mailable
    {
        return new SubscriptionStartedMail($this->localized($this->packageName, $locale), $this->endDate, $locale);
    }

    protected function params(): array
    {
        return ['package' => $this->packageName, 'ends' => $this->endDate];
    }
}
