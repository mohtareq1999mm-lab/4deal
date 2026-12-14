<?php

namespace Modules\Ads\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An Admin suspended an ad (`mode` is `correction` or `final`). Dispatched after the suspension committed.
 */
class AdSuspended implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $adId, public int $userId, public string $mode, public string $reason) {}
}
