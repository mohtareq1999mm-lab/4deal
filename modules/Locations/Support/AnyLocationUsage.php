<?php

namespace Modules\Locations\Support;

use Modules\Locations\Contracts\LocationUsage;
use Modules\Locations\Models\Location;

/**
 * The bound LocationUsage: a location is used when any adapter tagged `location.usage` says so. A module that stores a
 * location tags its own adapter in its provider; Locations never knows which modules do.
 */
class AnyLocationUsage implements LocationUsage
{
    /**
     * @param  iterable<LocationUsage>  $adapters
     */
    public function __construct(private iterable $adapters) {}

    public function isUsed(Location $location): bool
    {
        foreach ($this->adapters as $adapter) {
            if ($adapter->isUsed($location)) {
                return true;
            }
        }

        return false;
    }
}
