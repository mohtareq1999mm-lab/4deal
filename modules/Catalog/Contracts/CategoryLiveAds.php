<?php

namespace Modules\Catalog\Contracts;

/**
 * Counts the live, unexpired ads in categories, for the hide warning (Epic 7 D17). The Ads module binds the implementation.
 */
interface CategoryLiveAds
{
    /**
     * @param  list<int>  $categoryIds
     */
    public function countLiveAds(array $categoryIds): int;
}
