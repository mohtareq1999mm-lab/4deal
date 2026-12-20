<?php

namespace Modules\Reviews\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Reviews\Models\Review;

/**
 * A review as the Admin sees it in the queue (Epic 9 D15). Load `ad` (with trashed) and `user` first. `ad` is null once the ad is purged (D11).
 *
 * @property Review $resource
 */
class AdminReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $review = $this->resource;
        $ad = $review->ad;

        return [
            'id' => $review->id,
            'ad' => $ad === null ? null : ['id' => $ad->id, 'title' => $ad->title, 'status' => $ad->status->value, 'deleted' => $ad->trashed()],
            'reviewer' => ['id' => $review->user_id, 'name' => $review->user->name],
            'advertiser_id' => $review->advertiser_id,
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
