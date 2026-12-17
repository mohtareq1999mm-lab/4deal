<?php

namespace Tests\Unit\Coupons;

use Illuminate\Support\Carbon;
use Modules\Coupons\Enums\CouponStatus;
use Modules\Coupons\Enums\CouponUseState;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponBatch;
use Modules\Coupons\Models\CouponUse;
use Tests\TestCase;

class CouponStatusTest extends TestCase
{
    /**
     * @param  list<CouponUseState>  $states
     */
    private function coupon(array $states, bool $couponDisabled = false, bool $batchDisabled = false, bool $expired = false, int $usesPerCoupon = 3): Coupon
    {
        $batch = new CouponBatch(['is_disabled' => $batchDisabled, 'uses_per_coupon' => $usesPerCoupon, 'ends_at' => $expired ? Carbon::now()->subDay() : Carbon::now()->addDay()]);
        $coupon = new Coupon(['is_disabled' => $couponDisabled]);
        $coupon->setRelation('batch', $batch);
        $coupon->setRelation('uses', collect(array_map(fn (CouponUseState $state): CouponUse => new CouponUse(['state' => $state]), $states)));

        return $coupon;
    }

    public function test_t_c_e6_05_03_status_follows_the_order_used_reserved_disabled_expired_unused(): void
    {
        $confirmed = CouponUseState::Confirmed;
        $reserved = CouponUseState::Reserved;
        $released = CouponUseState::Released;

        $this->assertSame(CouponStatus::Used, $this->coupon([$reserved, $confirmed], true, true, true)->status());
        $this->assertSame(CouponStatus::Reserved, $this->coupon([$released, $reserved], true, true, true)->status());
        $this->assertSame(CouponStatus::Disabled, $this->coupon([$released], true, false, true)->status());
        $this->assertSame(CouponStatus::Disabled, $this->coupon([], false, true, true)->status());
        $this->assertSame(CouponStatus::Expired, $this->coupon([$released], expired: true)->status());
        $this->assertSame(CouponStatus::Unused, $this->coupon([$released])->status());
    }

    public function test_uses_left_counts_reserved_and_confirmed_only(): void
    {
        $coupon = $this->coupon([CouponUseState::Confirmed, CouponUseState::Reserved, CouponUseState::Released], usesPerCoupon: 3);

        $this->assertSame(1, $coupon->usesLeft());
        $this->assertSame(0, $this->coupon([CouponUseState::Confirmed], usesPerCoupon: 1)->usesLeft());
    }
}
