<?php

namespace Modules\Subscriptions\Enums;

/**
 * Where a subscription came from. `purchase` is written only by Epic 5.
 */
enum SubscriptionSource: string
{
    case Purchase = 'purchase';
    case AdminGift = 'admin_gift';
}
