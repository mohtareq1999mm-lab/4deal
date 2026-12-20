<?php

namespace Modules\Ads\Support;

use Modules\Ads\Repositories\AdSearchRepository;
use Modules\Catalog\Contracts\CategoryLiveAds;
use Modules\Locations\Contracts\LocationLiveAds;

/**
 * The hide warning's count (Epic 7 D17): live ads that have not passed `expires_at`.
 */
class AdLiveCount implements CategoryLiveAds, LocationLiveAds
{
    public function __construct(private AdSearchRepository $ads) {}

    public function countLiveAds(array|int $scope): int
    {
        return is_array($scope) ? $this->ads->countLiveInCategories($scope) : $this->ads->countLiveInLocation($scope);
    }
}
