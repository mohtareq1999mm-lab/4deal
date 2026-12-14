<?php

namespace Modules\Ads\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * `ads:purge` removed an ad for good, one month after it was deleted. Dispatched after the removal committed; Epic 9
 * removes the ad's reviews on it.
 */
class AdPurged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $adId) {}
}
