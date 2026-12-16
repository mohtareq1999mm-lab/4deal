<?php

namespace Modules\Subscriptions\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Notification\Notifications\AccountNotification;
use Modules\Subscriptions\Mail\SubscriptionEndedMail;

/**
 * A subscription ended and its published ads stopped (D14).
 */
class SubscriptionEndedNotification extends AccountNotification
{
    /**
     * @param  array<string, string>  $packageName  Package name by locale.
     */
    public function __construct(public array $packageName)
    {
        parent::__construct();
    }

    protected function event(): string
    {
        return 'subscription_ended';
    }

    protected function mailable(string $locale): Mailable
    {
        return new SubscriptionEndedMail($this->localized($this->packageName, $locale), $locale);
    }

    protected function params(): array
    {
        return ['package' => $this->packageName];
    }
}
