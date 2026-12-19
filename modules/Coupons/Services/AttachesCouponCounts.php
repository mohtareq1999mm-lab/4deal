<?php

namespace Modules\Coupons\Services;

use Illuminate\Database\Eloquent\Model;

/**
 * Sets `coupon_counts` (by status, D12) on batches or partners in one query. Needs a `$coupons` repository.
 */
trait AttachesCouponCounts
{
    /**
     * @param  'batch'|'partner'  $groupBy
     * @param  iterable<Model>  $models
     */
    private function attachCouponCounts(string $groupBy, iterable $models): void
    {
        $counts = $this->coupons->countsByStatus($groupBy, array_map(fn (Model $model): int => $model->getKey(), [...$models]));

        foreach ($models as $model) {
            $model->setAttribute('coupon_counts', $counts[$model->getKey()]);
        }
    }
}
