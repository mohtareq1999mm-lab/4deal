<?php

namespace Modules\Coupons\Http\Resources;

use Illuminate\Http\Request;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponUse;

/**
 * One coupon with each use: the User (name, email, mobile), the payment request id, the state and the times.
 *
 * @property Coupon $resource
 */
class CouponDetailResource extends CouponDashboardResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'uses' => $this->resource->uses->map(fn (CouponUse $use): array => [
                'id' => $use->id,
                'user' => [
                    'id' => $use->user_id,
                    'name' => $use->user->name,
                    'email' => $use->user->email,
                    'mobile' => $use->user->mobile,
                ],
                'payment_request_id' => $use->payment_request_id,
                'state' => $use->state->value,
                'reserved_at' => $use->reserved_at->toIso8601String(),
                'confirmed_at' => $use->confirmed_at?->toIso8601String(),
                'released_at' => $use->released_at?->toIso8601String(),
            ])->all(),
        ];
    }
}
