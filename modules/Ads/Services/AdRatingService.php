<?php

namespace Modules\Ads\Services;

use Modules\Ads\Repositories\AdRepository;

/**
 * The ad's stored review numbers (Epic 9 D9). The Reviews module computes them; this is the only way it writes these
 * `ads` columns.
 */
class AdRatingService
{
    public function __construct(private AdRepository $ads, private AdSearchIndexService $index) {}

    /**
     * Stores the numbers and reindexes the ad, so the `good_reviews` sort follows them.
     *
     * @param  array{review_count: int, good_review_count: int, rating_average: float}  $numbers
     */
    public function storeReviewNumbers(int $adId, array $numbers): void
    {
        $this->ads->storeReviewNumbers($adId, $numbers);
        $this->index->reindexAds([$adId]);
    }
}
