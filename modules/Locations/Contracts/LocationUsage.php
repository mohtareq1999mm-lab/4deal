<?php

namespace Modules\Locations\Contracts;

use Modules\Locations\Models\Location;

/**
 * Tells whether anything outside this module points at a location (an account's area, an ad's location).
 * A used location cannot be removed. Each module that stores a location implements this and tags its adapter
 * `location.usage`; Locations asks them all (AnyLocationUsage).
 */
interface LocationUsage
{
    public function isUsed(Location $location): bool;
}
