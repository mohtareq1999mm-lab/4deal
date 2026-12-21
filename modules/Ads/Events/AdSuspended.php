<?php

namespace Modules\Ads\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Admin\Models\Admin;

/**
 * An Admin (`actor`) suspended an ad (`mode` is `correction` or `final`). Dispatched after the suspension committed.
 */
class AdSuspended implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $adId, public int $userId, public string $mode, public string $reason, public Admin $actor) {}
}
