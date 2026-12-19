<?php

namespace Modules\Coupons\Support;

/**
 * What a coupon does to a price, and the coupon terms to freeze on the request (D8). Whole EGP.
 */
final readonly class CouponQuote
{
    public function __construct(
        public int $couponId,
        public string $code,
        public string $discountType,
        public int $discountValue,
        public int $price,
        public int $discount,
        public int $total,
    ) {}
}
