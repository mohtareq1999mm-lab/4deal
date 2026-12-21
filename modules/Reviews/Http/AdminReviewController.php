<?php

namespace Modules\Reviews\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Reviews\Http\Requests\BulkRejectReviewRequest;
use Modules\Reviews\Http\Requests\BulkReviewRequest;
use Modules\Reviews\Http\Requests\RejectReviewRequest;
use Modules\Reviews\Http\Requests\ReviewQueueRequest;
use Modules\Reviews\Http\Resources\AdminReviewResource;
use Modules\Reviews\Services\ReviewModerationService;

class AdminReviewController extends Controller
{
    public function __construct(private ReviewModerationService $moderation) {}

    /**
     * List the review queue
     *
     * Reviews oldest first, paginated. Filter by `status` (`pending`, `approved`, `rejected`), `ad_id` and the Cairo dates `created_from` and `created_to`. Each item: `id`, `ad` (`id`, `title`, `status`, `deleted`), `reviewer` (`id`, `name`), `advertiser_id`, `ad_stars`, `advertiser_stars`, `comment`, `status`, `rejection_reason`, `created_at`, `updated_at`. An edited review stays at its place with its new content. Reviews of a purged ad are not listed (D25).
     *
     * **Permission:** `reviews.moderate` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: unknown `status`, a bad date, `created_to` before `created_from`, or `per_page` out of range.
     *
     * **Tests:** TC-E9-02-03, TC-E9-02-04, TC-E9-02-11.
     *
     * @errors validation.failed
     */
    #[Response(200, 'A page of reviews (`meta` has `page`, `per_page`, `total`, `last_page`).')]
    public function index(ReviewQueueRequest $request): JsonResponse
    {
        /** @var array{status?: string|null, ad_id?: int|null, created_from?: string|null, created_to?: string|null} $filters */
        $filters = $request->safe()->except(['per_page', 'page']);
        $page = $this->moderation->queue($filters, ApiResponse::perPage($request));

        return ApiResponse::success(AdminReviewResource::collection($page->items())->resolve(), ApiResponse::pageMeta($page));
    }

    /**
     * Approve a review
     *
     * A pending review becomes `approved`: it shows and counts. The ad's `review_count`, `good_review_count` and `rating_average` and the advertiser rating are recomputed from the approved reviews and the ad is reindexed for search. Reviews on paused, expired, suspended or deleted ads can be approved too. Audited as `review.approved` (status change and review id, never the comment). The reviewer gets no message.
     *
     * **Permission:** `reviews.moderate` (Admin bearer token).
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such review.
     * - 409 `ads.invalid_state`: the review is not pending, or its ad was purged.
     *
     * **Tests:** TC-E9-02-01, TC-E9-02-02, TC-E9-02-05, D25.
     *
     * @errors http.not_found ads.invalid_state
     */
    #[Response(200, 'The review, `approved`, as in the queue.')]
    public function approve(Request $request, int $review): JsonResponse
    {
        return ApiResponse::success(new AdminReviewResource($this->moderation->approve($this->admin($request), $review)));
    }

    /**
     * Reject a review
     *
     * Needs a `reason` of 10 to 500 characters that tells the reviewer what to change. A pending review becomes `rejected` and does not show or count; the numbers are recomputed. The reviewer gets an app notification and an email with the reason and can edit the review to resubmit it. Audited as `review.rejected` with the reason, never the comment.
     *
     * **Permission:** `reviews.moderate` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `reason` missing, under 10 or over 500 characters.
     * - 404 `http.not_found`: no such review.
     * - 409 `ads.invalid_state`: the review is not pending, or its ad was purged.
     *
     * **Tests:** TC-E9-02-03, TC-E9-02-05, TC-E9-02-09, TC-E9-02-10, D25.
     *
     * @errors validation.failed http.not_found ads.invalid_state
     */
    #[Response(200, 'The review, `rejected`, as in the queue.')]
    public function reject(RejectReviewRequest $request, int $review): JsonResponse
    {
        return ApiResponse::success(new AdminReviewResource($this->moderation->reject($this->admin($request), $review, $request->validated('reason'))));
    }

    /**
     * Approve reviews in bulk
     *
     * Approves every pending review in `ids` (1 to 100). Unknown ids, reviews that are not pending and reviews of a purged ad are skipped. One audit entry `review.approved` per review; the numbers of each touched ad and advertiser are recomputed once.
     *
     * **Permission:** `reviews.moderate` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `ids` missing, empty, over 100 ids, or not integers.
     *
     * **Tests:** TC-E9-02-06, TC-E9-02-08.
     *
     * @errors validation.failed
     */
    #[Response(200, '`done`: the approved ids; `skipped`: the other ids.')]
    public function bulkApprove(BulkReviewRequest $request): JsonResponse
    {
        /** @var list<int> $ids */
        $ids = $request->validated('ids');

        return ApiResponse::success($this->moderation->bulkApprove($this->admin($request), $ids));
    }

    /**
     * Reject reviews in bulk
     *
     * Rejects every pending review in `ids` (1 to 100) with one `reason` of 10 to 500 characters. Unknown ids, reviews that are not pending and reviews of a purged ad are skipped. One audit entry `review.rejected` and one notification (app and email) per review.
     *
     * **Permission:** `reviews.moderate` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `ids` missing, empty, over 100 ids or not integers; `reason` missing, under 10 or over 500 characters.
     *
     * **Tests:** TC-E9-02-07, TC-E9-02-08, TC-E9-02-09.
     *
     * @errors validation.failed
     */
    #[Response(200, '`done`: the rejected ids; `skipped`: the other ids.')]
    public function bulkReject(BulkRejectReviewRequest $request): JsonResponse
    {
        /** @var list<int> $ids */
        $ids = $request->validated('ids');

        return ApiResponse::success($this->moderation->bulkReject($this->admin($request), $ids, $request->validated('reason')));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
