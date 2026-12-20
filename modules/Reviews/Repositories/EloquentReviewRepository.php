<?php

namespace Modules\Reviews\Repositories;

use Modules\Reviews\Models\Review;

class EloquentReviewRepository implements ReviewRepository
{
    public function findByUser(int $adId, int $userId): ?Review
    {
        return Review::query()->where('ad_id', $adId)->where('user_id', $userId)->first();
    }

    public function create(array $attributes): Review
    {
        return Review::query()->create($attributes);
    }

    public function update(Review $review, array $attributes): Review
    {
        $review->fill($attributes)->save();

        return $review;
    }
}
