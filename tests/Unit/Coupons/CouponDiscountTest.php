<?php

namespace Tests\Unit\Coupons;

use Modules\Coupons\Support\CouponDiscount;
use PHPUnit\Framework\TestCase;

class CouponDiscountTest extends TestCase
{
    public function test_t_c_e6_03_06_percent_rounds_half_up_and_fixed_is_capped_at_the_price(): void
    {
        $this->assertSame(15, CouponDiscount::of('percent', 10, 150));
        $this->assertSame(3, CouponDiscount::of('percent', 10, 25)); // 2.5 rounds up
        $this->assertSame(2, CouponDiscount::of('percent', 10, 24)); // 2.4 rounds down
        $this->assertSame(0, CouponDiscount::of('percent', 1, 49));  // 0.49
        $this->assertSame(1, CouponDiscount::of('percent', 1, 50));  // 0.5
        $this->assertSame(300, CouponDiscount::of('percent', 100, 300));
        $this->assertSame(50, CouponDiscount::of('fixed', 50, 300));
        $this->assertSame(300, CouponDiscount::of('fixed', 500, 300));
    }
}
