<?php

namespace Modules\Reviews\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Reviews\Models\Review;

/**
 * The reviewer's own view of their review, in any status, with the rejection reason (Epic 9 D14).
 *
 * @property Review $resource
 */
class MyReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $review = $this->resource;

        return [
            'id' => $review->id,
            'ad_id' => $review->ad_id,
            'ad_stars' => $review->ad_stars,
            'advertiser_stars' => $review->advertiser_stars,
            'comment' => $review->comment,
            'status' => $review->status->value,
            'rejection_reason' => $review->rejection_reason,
            'created_at' => $review->created_at->toIso8601String(),
            'updated_at' => $review->updated_at->toIso8601String(),
        ];
    }
}
