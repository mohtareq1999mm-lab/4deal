<?php

namespace Modules\Ads\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An Admin moved an ad to another category (single or batch move). Dispatched after the move committed.
 */
class AdMoved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $adId, public int $oldCategoryId, public int $newCategoryId) {}
}
