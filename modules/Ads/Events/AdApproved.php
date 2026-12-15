<?php

namespace Modules\Ads\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An Admin approved a new ad. Dispatched after the approval committed.
 */
class AdApproved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $adId, public int $userId) {}
}
