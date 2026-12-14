<?php

namespace Modules\Ads\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * `ads:expire` moved a live or paused ad to `expired`. Dispatched after the change committed.
 */
class AdExpired implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $adId, public int $userId) {}
}
