<?php

namespace Modules\Reviews\Services;

use Modules\Ads\Services\AdSearchIndexService;
use Modules\Reviews\Repositories\ReviewRepository;

/**
 * Recomputes in full (never +1/-1) the ad numbers (D9) and the advertiser ratings (D10) from the approved reviews.
 * Call it after the decision committed, so each run reads every committed decision and the last run is right.
 */
class ReviewNumbersService
{
    public function __construct(private ReviewRepository $reviews, private AdSearchIndexService $index) {}

    /**
     * @param  array<int|null>  $adIds  A purged review has no ad (D11).
     * @param  array<int>  $advertiserIds
     */
    public function refresh(array $adIds, array $advertiserIds): void
    {
        foreach (array_unique(array_filter($adIds)) as $adId) {
            $this->index->storeReviewNumbers($adId, $this->reviews->adNumbers($adId));
        }

        foreach (array_unique($advertiserIds) as $advertiserId) {
            $this->reviews->refreshAdvertiserRating($advertiserId);
        }
    }
}
