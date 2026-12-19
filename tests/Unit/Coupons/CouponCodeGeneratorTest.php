<?php

namespace Tests\Unit\Coupons;

use Modules\Coupons\Support\CouponCodeGenerator;
use PHPUnit\Framework\TestCase;

class CouponCodeGeneratorTest extends TestCase
{
    public function test_t_c_e6_02_04_code_is_the_prefix_plus_the_set_number_of_digits(): void
    {
        $generator = new CouponCodeGenerator;

        foreach ([6, 8, 12] as $digits) {
            for ($i = 0; $i < 50; $i++) {
                $this->assertMatchesRegularExpression('/^KFC\d{'.$digits.'}$/', $generator->make('KFC', $digits));
            }
        }
    }
}
