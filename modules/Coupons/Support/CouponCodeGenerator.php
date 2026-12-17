<?php

namespace Modules\Coupons\Support;

/**
 * Makes one coupon code: the prefix plus random digits. Uniqueness is the service's job.
 */
class CouponCodeGenerator
{
    public function make(string $prefix, int $digits): string
    {
        $code = $prefix;

        for ($i = 0; $i < $digits; $i++) {
            $code .= random_int(0, 9);
        }

        return $code;
    }
}
