<?php

namespace Modules\Coupons\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Coupons\Models\Coupon;

/**
 * The Admin view of one coupon.
 *
 * @property Coupon $resource
 */
class CouponResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $coupon = $this->resource;

        return [
            'id' => $coupon->id,
            'coupon_batch_id' => $coupon->coupon_batch_id,
            'code' => $coupon->code,
            'is_disabled' => $coupon->is_disabled,
            'status' => $coupon->status()->value,
        ];
    }
}
