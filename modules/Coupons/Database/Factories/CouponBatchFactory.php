<?php

namespace Modules\Coupons\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Coupons\Models\CouponBatch;
use Modules\Coupons\Models\Partner;

/**
 * @extends Factory<CouponBatch>
 */
class CouponBatchFactory extends Factory
{
    protected $model = CouponBatch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'partner_id' => Partner::factory(),
            'name' => 'Batch '.fake()->unique()->numerify('####'),
            'quantity' => 1,
            'prefix' => 'ABC',
            'digits' => 6,
            'discount_type' => 'percent',
            'discount_value' => 10,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'uses_per_coupon' => 1,
            'package_ids' => [],
            'is_disabled' => false,
        ];
    }
}
