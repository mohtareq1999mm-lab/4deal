<?php

namespace Modules\Coupons\Http\Resources;

use App\Support\Time\BusinessTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Coupons\Models\CouponBatch;

/**
 * The Admin view of a batch. Dates are Cairo dates; `coupon_counts` is set by the service.
 *
 * @property CouponBatch $resource
 */
class CouponBatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $batch = $this->resource;
        $time = app(BusinessTime::class);

        return [
            'id' => $batch->id,
            'partner_id' => $batch->partner_id,
            'name' => $batch->name,
            'quantity' => $batch->quantity,
            'prefix' => $batch->prefix,
            'digits' => $batch->digits,
            'discount_type' => $batch->discount_type,
            'discount_value' => $batch->discount_value,
            'starts_at' => $time->local($batch->starts_at)->format('Y-m-d'),
            'ends_at' => $time->local($batch->ends_at)->format('Y-m-d'),
            'uses_per_coupon' => $batch->uses_per_coupon,
            'package_ids' => $batch->package_ids,
            'is_disabled' => $batch->is_disabled,
            'coupon_counts' => $batch->coupon_counts,
        ];
    }
}
