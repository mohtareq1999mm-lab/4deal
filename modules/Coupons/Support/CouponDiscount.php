<?php

namespace Modules\Coupons\Support;

/**
 * The discount of a coupon on a price, in whole EGP (D3): a percentage rounds half up, a fixed amount is capped at the price.
 */
class CouponDiscount
{
    /**
     * @param  string  $type  `percent` or `fixed`.
     */
    public static function of(string $type, int $value, int $price): int
    {
        return $type === 'percent' ? intdiv($price * $value + 50, 100) : min($value, $price);
    }
}
