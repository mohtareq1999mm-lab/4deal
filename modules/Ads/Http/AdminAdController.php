<?php

namespace Modules\Ads\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Ads\Http\Requests\ListAdsForAdminRequest;
use Modules\Ads\Http\Requests\RejectAdRequest;
use Modules\Ads\Http\Requests\ReviewQueueRequest;
use Modules\Ads\Http\Resources\AdminAdDetailResource;
use Modules\Ads\Http\Resources\AdminAdResource;
use Modules\Ads\Http\Resources\ReviewQueueItemResource;
use Modules\Ads\Services\AdReviewService;

class AdminAdController extends Controller
{
    public function __construct(private AdReviewService $review) {}

    /**
     * List the review queue
     *
     * New ads, resubmissions and open revisions (types `new`, `resubmit`, `edit`, `replace`, `correction`), oldest submission first. Filter by `type`, `category_id` (the category and all its subcategories), `governorate_id` or `area_id`, and the Cairo dates `submitted_from` and `submitted_to`. An edit item lists the fields it changes in `changed`, with the live value in `current` and the new value in `proposed`.
     *
     * **Permission:** `ads.review` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: unknown `type`, unknown category or location, a bad date, or `submitted_to` before `submitted_from`.
     *
     * **Tests:** TC-E3-02-01, TC-E3-02-02, TC-E3-02-09.
     *
     * @errors validation.failed
     */
    #[Response(200, 'A page of queue items (`meta` has `page`, `per_page`, `total`, `last_page`).')]
    public function queue(ReviewQueueRequest $request): JsonResponse
    {
        $page = $this->review->queue($request->validated(), ApiResponse::perPage($request));

        return ApiResponse::success(ReviewQueueItemResource::collection($page->items())->resolve(), $this->meta($page));
    }

    /**
     * List ads
     *
     * Every ad that is not deleted, newest first. Filter by `status`, `category_id` (exact category), `area_id` and `user_id`. This is the list the move and suspension actions start from.
     *
     * **Permission:** `ads.review` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: unknown `status`, category, area or user, or `per_page` out of range.
     *
     * **Tests:** TC-E3-02-09.
     *
     * @errors validation.failed
     */
    #[Response(200, 'A page of ads (`meta` has `page`, `per_page`, `total`, `last_page`).')]
    public function index(ListAdsForAdminRequest $request): JsonResponse
    {
        $page = $this->review->list($request->safe()->except(['per_page', 'page']), ApiResponse::perPage($request));

        return ApiResponse::success(AdminAdResource::collection($page->items())->resolve(), $this->meta($page));
    }

    /**
     * Show an ad
     *
     * The ad as its owner sees it, plus the owner and `review`: the type of what is waiting, when it was submitted and the difference from the live version (`null` when nothing is waiting).
     *
     * **Permission:** `ads.review` (Admin bearer token).
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such ad.
     *
     * **Tests:** TC-E3-02-09.
     *
     * @errors http.not_found
     */
    #[Response(200, 'The ad with its owner and the pending review.')]
    public function show(int $ad): JsonResponse
    {
        return ApiResponse::success(new AdminAdDetailResource($this->review->show($ad)));
    }

    /**
     * Approve an ad
     *
     * Publishes a pending ad: `published_at` is now and `expires_at` is the end of the Cairo day `free_ad_duration_days` days later. A category hidden after the ad was submitted does not block it. The owner gets an email and the action is audited as `ad.approved`. Approving an open revision is added with the edits stage; until then an ad that is not pending answers 409.
     *
     * **Permission:** `ads.review` (Admin bearer token).
     *
     * **Errors**
     *
     * - 409 `ads.invalid_state`: the ad is not pending.
     * - 422 `catalog.category_not_postable`: the ad's category is no longer a leaf subcategory.
     * - 404 `http.not_found`: no such ad.
     *
     * **Tests:** TC-E3-02-03, TC-E3-02-05, TC-E3-02-06, TC-E2-01-30.
     *
     * @errors ads.invalid_state catalog.category_not_postable http.not_found
     */
    #[Response(200, 'The live ad.')]
    public function approve(Request $request, int $ad): JsonResponse
    {
        return ApiResponse::success(new AdminAdDetailResource($this->review->approve($this->admin($request), $ad)));
    }

    /**
     * Reject an ad
     *
     * Needs a `reason` (up to 1000 characters) that the owner sees. A pending ad becomes `rejected` and stops holding its slot. When the ad is not pending but has an open revision, only that revision is rejected: the ad keeps its slot and its live version. The owner gets an email and the action is audited as `ad.rejected`.
     *
     * **Permission:** `ads.review` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `reason` missing or over 1000 characters.
     * - 409 `ads.invalid_state`: nothing is waiting for review on this ad.
     * - 404 `http.not_found`: no such ad.
     *
     * **Tests:** TC-E3-02-04, TC-E3-02-05, TC-E3-02-06, TC-E3-02-07, TC-E3-02-08.
     *
     * @errors validation.failed ads.invalid_state http.not_found
     */
    #[Response(200, 'The ad after the rejection.')]
    public function reject(RejectAdRequest $request, int $ad): JsonResponse
    {
        return ApiResponse::success(new AdminAdDetailResource($this->review->reject($this->admin($request), $ad, $request->validated('reason'))));
    }

    /**
     * @return array{page: int, per_page: int, total: int, last_page: int}
     */
    private function meta(LengthAwarePaginator $page): array
    {
        return ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()];
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
