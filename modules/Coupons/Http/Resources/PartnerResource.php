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
            // Set by PartnerService::withCounts. shortcut: reserved and used read 0 until coupon uses exist (#93).
            'batches_count' => $partner->getAttribute('batches_count'),
            'coupon_counts' => $partner->getAttribute('coupon_counts'),
        ];
    }
}
