<?php

namespace Modules\Ads\Support;

use Modules\Ads\Repositories\AdRepository;
use Modules\Locations\Contracts\LocationUsage;
use Modules\Locations\Models\Location;

/**
 * A location is used while an ad that is not soft-deleted has it as its area (D43). Tagged `location.usage` by
 * AdsServiceProvider. A soft-deleted ad still holds the foreign key, so removal is also refused until the ad is purged.
 */
class AdLocationUsage implements LocationUsage
{
    public function __construct(private AdRepository $ads) {}

    public function isUsed(Location $location): bool
    {
        return $this->ads->existsInLocation($location->id);
    }
}
