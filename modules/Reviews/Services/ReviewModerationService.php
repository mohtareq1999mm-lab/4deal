<?php

namespace Modules\Reviews\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Time\BusinessTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Reviews\Enums\ReviewStatus;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Notifications\ReviewRejectedNotification;
use Modules\Reviews\Repositories\ReviewRepository;

/**
 * What the Admin does with reviews (Epic 9 D6 to D8, D15): read the queue, approve and reject one or a batch. Only a
 * pending review is decided, whatever the state of its ad. Each decision is audited without the comment text, a rejection
 * notifies the reviewer after commit, and the numbers are recomputed once the decisions committed (D9, D10).
 */
class ReviewModerationService
{
    public const MAX_BULK = 100;

    public function __construct(
        private ReviewRepository $reviews,
        private ReviewNumbersService $numbers,
        private AuditLogger $audit,
        private BusinessTime $time,
    ) {}

    /**
     * @param  array{status?: string|null, ad_id?: int|null, created_from?: string|null, created_to?: string|null}  $filters  dates are Cairo dates
     * @return LengthAwarePaginator<int, Review>
     */
    public function queue(array $filters, int $perPage): LengthAwarePaginator
    {
        [$from, $to] = $this->time->utcRangeOfCairoDates($filters['created_from'] ?? null, $filters['created_to'] ?? null);
        $query = array_filter([
            'status' => $filters['status'] ?? null,
            'ad_id' => isset($filters['ad_id']) ? (int) $filters['ad_id'] : null,
            'from' => $from,
            'to' => $to,
        ], fn (mixed $value): bool => $value !== null);

        return $this->reviews->paginateForAdmin($query, $perPage);
    }

    /**
     * @throws ApiException 404 unknown review; 409 `ads.invalid_state` when the review is not pending or its ad was purged (D25)
     */
    public function approve(Admin $actor, int $reviewId): Review
    {
        $this->decideOne($actor, $reviewId, ReviewStatus::Approved, null);

        return $this->show($reviewId);
    }

    /**
     * @throws ApiException 404 unknown review; 409 `ads.invalid_state` when the review is not pending or its ad was purged (D25)
     */
    public function reject(Admin $actor, int $reviewId, string $reason): Review
    {
        $this->decideOne($actor, $reviewId, ReviewStatus::Rejected, $reason);

        return $this->show($reviewId);
    }

    /**
     * Unknown ids, reviews that are not pending and reviews of a purged ad are skipped (D7, D25).
     *
     * @param  list<int>  $reviewIds
     * @return array{done: list<int>, skipped: list<int>}
     */
    public function bulkApprove(Admin $actor, array $reviewIds): array
    {
        return $this->decideMany($actor, $reviewIds, ReviewStatus::Approved, null);
    }

    /**
     * One reason for the batch, one audit entry and one notification per review (D7, D8).
     *
     * @param  list<int>  $reviewIds
     * @return array{done: list<int>, skipped: list<int>}
     */
    public function bulkReject(Admin $actor, array $reviewIds, string $reason): array
    {
        return $this->decideMany($actor, $reviewIds, ReviewStatus::Rejected, $reason);
    }

    /**
     * @throws ApiException
     */
    private function show(int $reviewId): Review
    {
        return $this->reviews->findForAdmin($reviewId) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * @throws ApiException
     */
    private function decideOne(Admin $actor, int $reviewId, ReviewStatus $to, ?string $reason): void
    {
        $review = DB::transaction(function () use ($actor, $reviewId, $to, $reason): Review {
            $review = $this->reviews->findForUpdate($reviewId) ?? throw new ApiException(ErrorCode::NotFound);

            // shortcut: no review-specific code in the plan's list (D6), so a decided review reuses `ads.invalid_state`.
            if (! $this->isDecidable($review)) {
                throw new ApiException(ErrorCode::AdsInvalidState);
            }

            return $this->decide($actor, $review, $to, $reason);
        });

        $this->numbers->refresh([$review->ad_id], [$review->advertiser_id]);
    }

    /**
     * @param  list<int>  $reviewIds
     * @return array{done: list<int>, skipped: list<int>}
     */
    private function decideMany(Admin $actor, array $reviewIds, ReviewStatus $to, ?string $reason): array
    {
        $ids = array_values(array_unique($reviewIds));
        sort($ids); // A fixed lock order: two batches never wait on each other in a cycle.

        $decided = DB::transaction(function () use ($actor, $ids, $to, $reason): array {
            $decided = [];

            foreach ($ids as $id) {
                $review = $this->reviews->findForUpdate($id);

                if ($review !== null && $this->isDecidable($review)) {
                    $decided[] = $this->decide($actor, $review, $to, $reason);
                }
            }

            return $decided;
        });

        $this->numbers->refresh(
            array_map(fn (Review $review): ?int => $review->ad_id, $decided),
            array_map(fn (Review $review): int => $review->advertiser_id, $decided),
        );
        $done = array_map(fn (Review $review): int => $review->id, $decided);

        return ['done' => $done, 'skipped' => array_values(array_diff($ids, $done))];
    }

    /**
     * Only a pending review whose ad still exists: a purged ad's review keeps its stars out of every count for good (D25).
     */
    private function isDecidable(Review $review): bool
    {
        return $review->status === ReviewStatus::Pending && $review->ad_id !== null;
    }

    /**
     * Writes the decision of a locked pending review, audits it (status and reason, never the comment) and notifies a rejection.
     */
    private function decide(Admin $actor, Review $review, ReviewStatus $to, ?string $reason): Review
    {
        $this->reviews->update($review, ['status' => $to, 'rejection_reason' => $reason]);
        $this->audit->log(
            $to === ReviewStatus::Approved ? 'review.approved' : 'review.rejected',
            $review,
            ['status' => ReviewStatus::Pending->value],
            ['status' => $to->value],
            reason: $reason,
            actor: $actor,
        );

        if ($reason !== null) {
            $review->user->notify(new ReviewRejectedNotification($review->ad_id, (string) $review->ad?->title, $reason));
        }

        return $review;
    }
}
