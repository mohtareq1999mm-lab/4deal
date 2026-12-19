<?php

namespace Modules\Coupons\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponBatch;

/**
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    protected $model = Coupon::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'coupon_batch_id' => CouponBatch::factory(),
            'code' => 'ABC'.fake()->unique()->numerify('########'),
            'is_disabled' => false,
        ];
    }
}
