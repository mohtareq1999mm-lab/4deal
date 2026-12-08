<?php

namespace Modules\Identity\Support;

use Modules\Identity\Repositories\UserRepository;
use Modules\Locations\Contracts\LocationUsage;
use Modules\Locations\Models\Location;

/**
 * A location is used while any account has it as its area. Epic 3 adds the ad check on top of this.
 */
class UserLocationUsage implements LocationUsage
{
    public function __construct(private UserRepository $users) {}

    public function isUsed(Location $location): bool
    {
        return $this->users->hasAreaId($location->id);
    }
}
