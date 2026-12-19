<?php

namespace Modules\Coupons\Http\Resources;

use App\Support\Time\BusinessTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Coupons\Models\Coupon;

/**
 * A coupon row of the Admin dashboard: status, uses left, its batch terms and its partner. The detail adds the uses.
 *
 * @property Coupon $resource
 */
class CouponDashboardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $coupon = $this->resource;
        $batch = $coupon->batch;
        $time = app(BusinessTime::class);

        return [
            'id' => $coupon->id,
            'code' => $coupon->code,
            'is_disabled' => $coupon->is_disabled,
            'status' => $coupon->status()->value,
            'uses_left' => $coupon->usesLeft(),
            'batch' => [
                'id' => $batch->id,
                'name' => $batch->name,
                'discount_type' => $batch->discount_type,
                'discount_value' => $batch->discount_value,
                'starts_at' => $time->local($batch->starts_at)->format('Y-m-d'),
                'ends_at' => $time->local($batch->ends_at)->format('Y-m-d'),
                'uses_per_coupon' => $batch->uses_per_coupon,
                'is_disabled' => $batch->is_disabled,
            ],
            'partner' => [
                'id' => $batch->partner->id,
                'name' => $batch->partner->name,
            ],
        ];
    }
}
