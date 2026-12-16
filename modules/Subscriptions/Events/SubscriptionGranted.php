<?php

namespace Modules\Subscriptions\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Subscriptions\Models\Subscription;

/**
 * `SubscriptionService::grant` created a subscription (a purchase or a gift). Dispatched inside the grant's transaction,
 * so a listener's writes commit or roll back with it: Ads brings the owner's stopped ads back (D12).
 */
class SubscriptionGranted
{
    use Dispatchable;

    public function __construct(public Subscription $subscription) {}
}
