<?php

namespace Modules\Coupons\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Coupons\Models\Partner;

/**
 * The Admin view of a partner with its batch count and coupon counts by status.
 *
 * @property Partner $resource
 */
class PartnerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $partner = $this->resource;

        return [
            'id' => $partner->id,
            'name' => $partner->name,
            'contact_name' => $partner->contact_name,
            'phone' => $partner->phone,
            'email' => $partner->email,
            'note' => $partner->note,
            'is_hidden' => $partner->is_hidden,
            // shortcut: batches and coupons do not exist yet, so every count is 0; #91 (batches) and #93 (uses) fill them.
            'batches_count' => 0,
            'coupon_counts' => ['unused' => 0, 'reserved' => 0, 'used' => 0, 'expired' => 0, 'disabled' => 0],
        ];
    }
}
