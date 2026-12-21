<?php

namespace Modules\Ads\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * `ads:purge` removed an ad for good, one month after it was deleted. Dispatched after the removal committed; Epic 9
 * clears the ad's review stars and text on it (Epic 9 D11).
 */
class AdPurged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $adId) {}
}
