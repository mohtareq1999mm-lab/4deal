<?php

namespace Modules\Ads\Contracts;

/**
 * The advertiser rating for the ad page box (Epic 9 D10, D12). The Reviews module binds the implementation, so the Ads module never reads review tables.
 */
interface AdvertiserRatings
{
    /**
     * The average advertiser stars (null when the count is 0) and the number of approved reviews with advertiser stars.
     *
     * @return array{stars: float|null, count: int}
     */
    public function forAdvertiser(int $advertiserId): array;
}
