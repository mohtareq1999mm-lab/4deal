<?php

namespace Modules\Subscriptions\Enums;

/**
 * `approved` is not started yet; the start and end ticks move it on.
 */
enum SubscriptionStatus: string
{
    case Approved = 'approved';
    case Active = 'active';
    case Ended = 'ended';
}
