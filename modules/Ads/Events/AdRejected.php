<?php

namespace Modules\Ads\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An Admin rejected a pending ad or an open revision (`revisionId`). Dispatched after the rejection committed.
 */
class AdRejected implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $adId, public int $userId, public string $reason, public ?int $revisionId = null) {}
}
