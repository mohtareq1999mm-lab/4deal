<?php

namespace Modules\Reviews\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use Modules\Reviews\Models\Review;

/**
 * An approved review as visitors see it (Epic 9 D13): the reviewer's first name only, never their id or full name. Load `user` first.
 *
 * @property Review $resource
 */
class PublicReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $review = $this->resource;

        return [
            'ad_stars' => $review->ad_stars,
            'advertiser_stars' => $review->advertiser_stars,
            'comment' => $review->comment,
            'reviewer_name' => Str::before(trim($review->user->name), ' '),
            'created_at' => $review->created_at->toIso8601String(),
        ];
    }
}
