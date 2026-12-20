<?php

namespace Modules\Reviews\Repositories;

use Modules\Reviews\Models\Review;

interface ReviewRepository
{
    /**
     * The user's one review of the ad, in any status (D14).
     */
    public function findByUser(int $adId, int $userId): ?Review;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Review;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Review $review, array $attributes): Review;
}
