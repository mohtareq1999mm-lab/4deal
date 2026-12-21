<?php

namespace Modules\Reviews\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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

    /**
     * The review with its ad (deleted ads included) and reviewer, as the Admin sees it (D15).
     */
    public function findForAdmin(int $reviewId): ?Review;

    /**
     * The review locked for a moderation decision, with its ad and reviewer.
     */
    public function findForUpdate(int $reviewId): ?Review;

    /**
     * The review queue (D15), oldest first. Reviews of a purged ad are left out (D25).
     *
     * @param  array{status?: string, ad_id?: int, from?: string, to?: string}  $filters  `from` and `to` are UTC date-times.
     * @return LengthAwarePaginator<int, Review>
     */
    public function paginateForAdmin(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * The approved reviews of the ad (D13), newest first, with their reviewer.
     *
     * @return LengthAwarePaginator<int, Review>
     */
    public function paginateApproved(int $adId, int $perPage): LengthAwarePaginator;

    /**
     * The ad's numbers from its approved reviews (D9): their count, how many have 4 or 5 ad stars, and the average ad stars (0 when none).
     *
     * @return array{review_count: int, good_review_count: int, rating_average: float}
     */
    public function adNumbers(int $adId): array;

    /**
     * Recomputes and stores the advertiser rating (D10) from their approved reviews that have advertiser stars, on any ad.
     */
    public function refreshAdvertiserRating(int $advertiserId): void;

    /**
     * The stored advertiser rating (D10); average 0 and count 0 when none is stored.
     *
     * @return array{average: float, count: int}
     */
    public function advertiserRating(int $advertiserId): array;

    /**
     * Clears the ad stars and comment of every review that lost its ad to a purge (D11), whatever its status.
     */
    public function clearPurgedAds(): void;
}
