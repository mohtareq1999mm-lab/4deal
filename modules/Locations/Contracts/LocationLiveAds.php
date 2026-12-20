<?php

namespace Modules\Locations\Contracts;

/**
 * Counts the live, unexpired ads in a location (an area, or every area of a governorate), for the hide warning
 * (Epic 7 D17). The Ads module binds the implementation.
 */
interface LocationLiveAds
{
    public function countLiveAds(int $locationId): int;
}
