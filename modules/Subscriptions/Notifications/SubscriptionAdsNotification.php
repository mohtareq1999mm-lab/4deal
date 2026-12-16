<?php

namespace Modules\Subscriptions\Notifications;

use Illuminate\Mail\Mailable;
use Modules\Notification\Notifications\AccountNotification;
use Modules\Subscriptions\Mail\SubscriptionAdsMail;

/**
 * What happens to the owner's stopped ads after a subscription ended (E4-09): `ads_grace_reminder`,
 * `ads_deleted_after_grace`, `ads_returned`, `ads_choice_open`, `ads_choice_24h`, `ads_choice_6h` and
 * `ads_choice_applied`. The params are raw counts, dates and the package name by locale.
 */
class SubscriptionAdsNotification extends AccountNotification
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(public string $event, public array $params)
    {
        parent::__construct();
    }

    protected function event(): string
    {
        return $this->event;
    }

    protected function mailable(string $locale): Mailable
    {
        $names = $this->params['package'] ?? null;
        $params = is_array($names) ? ['package' => $this->localized($names, $locale)] + $this->params : $this->params;

        return new SubscriptionAdsMail($this->event, $params, $locale);
    }

    protected function params(): array
    {
        return $this->params;
    }
}
