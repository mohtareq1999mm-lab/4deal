<?php

namespace Modules\Reviews\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Services\PublicAdService;
use Modules\Reviews\Enums\ReviewStatus;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Repositories\ReviewRepository;

/**
 * A user writes, reads and edits their one review of an ad (Epic 9 D2 to D5, D14).
 */
class ReviewService
{
    /** A new review is accepted on these ads unless deleted (D3); pending, rejected and suspended ads refuse it. */
    public const ACCEPTING_STATUSES = [AdStatus::Live, AdStatus::Expired, AdStatus::Paused];

    public function __construct(private ReviewRepository $reviews, private PublicAdService $ads, private ReviewNumbersService $numbers) {}

    /**
     * Order of the checks: no such ad (404), own ad, no reveal, ad state, second review.
     *
     * @param  array{ad_stars: int, advertiser_stars?: int|null, comment?: string|null}  $values
     *
     * @throws ApiException
     */
    public function create(int $userId, int $adId, array $values): Review
    {
        $ad = $this->ads->standingFor($adId, $userId);

        if ($ad->advertiserId === $userId) {
            throw new ApiException(ErrorCode::ReviewsOwnAd);
        }

        if (! $ad->revealedByUser) {
            throw new ApiException(ErrorCode::ReviewsNotEligible);
        }

        if ($ad->deleted || ! in_array($ad->status, self::ACCEPTING_STATUSES, true)) {
            throw new ApiException(ErrorCode::AdsInvalidState);
        }

        if ($this->reviews->findByUser($adId, $userId) !== null) {
            throw new ApiException(ErrorCode::ReviewsAlreadyExists);
        }

        try {
            return $this->reviews->create($this->content($values) + [
                'ad_id' => $adId,
                'user_id' => $userId,
                'advertiser_id' => $ad->advertiserId,
                'status' => ReviewStatus::Pending,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two requests at once: the unique (ad_id, user_id) key lets only one through.
            throw new ApiException(ErrorCode::ReviewsAlreadyExists);
        }
    }

    /**
     * The public list (D13): approved reviews of a public ad, newest first.
     *
     * @return LengthAwarePaginator<int, Review>
     *
     * @throws ApiException 404 when the ad is not public, the same rule as the ad page.
     */
    public function approved(int $adId, int $perPage): LengthAwarePaginator
    {
        $this->ads->find($adId);

        return $this->reviews->paginateApproved($adId, $perPage);
    }

    /**
     * @throws ApiException 404 when the user has no review of this ad.
     */
    public function mine(int $userId, int $adId): Review
    {
        return $this->reviews->findByUser($adId, $userId) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * Any edit sends the review back to pending (D5): an approved one leaves the counts until approved again, a rejected one
     * is resubmitted, a pending one is updated in place. The old rejection reason is cleared. The numbers are recomputed (D9, D10).
     *
     * @param  array{ad_stars: int, advertiser_stars?: int|null, comment?: string|null}  $values
     *
     * @throws ApiException
     */
    public function update(int $userId, int $adId, array $values): Review
    {
        $review = $this->reviews->update($this->mine($userId, $adId), $this->content($values) + [
            'status' => ReviewStatus::Pending,
            'rejection_reason' => null,
        ]);
        $this->numbers->refresh([$review->ad_id], [$review->advertiser_id]);

        return $review;
    }

    /**
     * On `AdPurged` (D11). The ad row is gone and its foreign key already set the reviews' `ad_id` to null, so this clears
     * every such review, not one ad's. The advertiser id and stars stay, so the advertiser rating does not change.
     */
    public function clearPurgedAds(): void
    {
        $this->reviews->clearPurgedAds();
    }

    /**
     * The whole content: an optional field left out is cleared.
     *
     * @param  array{ad_stars: int, advertiser_stars?: int|null, comment?: string|null}  $values
     * @return array{ad_stars: int, advertiser_stars: int|null, comment: string|null}
     */
    private function content(array $values): array
    {
        return [
            'ad_stars' => $values['ad_stars'],
            'advertiser_stars' => $values['advertiser_stars'] ?? null,
            'comment' => $values['comment'] ?? null,
        ];
    }
}
