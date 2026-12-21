<?php

namespace Modules\Reviews\Support;

use Modules\Ads\Contracts\AdvertiserRatings;
use Modules\Reviews\Repositories\ReviewRepository;

/**
 * Reads the stored advertiser rating (D10) for the ad page box (D12). A stored row can have count 0: then no stars.
 */
class StoredAdvertiserRatings implements AdvertiserRatings
{
    public function __construct(private ReviewRepository $reviews) {}

    public function forAdvertiser(int $advertiserId): array
    {
        $rating = $this->reviews->advertiserRating($advertiserId);

        return ['stars' => $rating['count'] > 0 ? $rating['average'] : null, 'count' => $rating['count']];
    }
}
