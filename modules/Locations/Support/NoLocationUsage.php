<?php

namespace Modules\Locations\Support;

use Modules\Locations\Contracts\LocationUsage;
use Modules\Locations\Models\Location;

/**
 * Default LocationUsage: nothing uses a location yet. Ticket #38 adds users.area_id and Epic 3 adds ad locations;
 * both must replace this with a real check, or a used location can be removed.
 */
class NoLocationUsage implements LocationUsage
{
    public function isUsed(Location $location): bool
    {
        return false;
    }
}
