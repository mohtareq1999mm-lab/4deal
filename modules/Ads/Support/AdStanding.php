<?php

namespace Modules\Ads\Support;

use Modules\Ads\Enums\AdStatus;

/**
 * Facts about one ad as seen by one user, for other modules to apply their own rules to (Epic 9 D2, D3): who owns it,
 * its status, whether it is deleted, and whether the user pressed "show number" on it.
 */
final readonly class AdStanding
{
    public function __construct(
        public int $advertiserId,
        public AdStatus $status,
        public bool $deleted,
        public bool $revealedByUser,
    ) {}
}
