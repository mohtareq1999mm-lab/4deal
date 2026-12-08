<?php

namespace Modules\Locations\Support;

use Modules\Locations\Contracts\LocationUsage;
use Modules\Locations\Models\Location;

/**
 * Default LocationUsage: nothing uses a location. Identity replaces it with the account-area check (UserLocationUsage);
 * Epic 3 must extend that with the ad-location check, or a location used by an ad can be removed.
 */
class NoLocationUsage implements LocationUsage
{
    public function isUsed(Location $location): bool
    {
        return false;
    }
}
