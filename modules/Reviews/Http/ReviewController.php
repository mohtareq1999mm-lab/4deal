<?php

namespace Modules\Reviews\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Models\User;
use Modules\Reviews\Http\Requests\PublicReviewListRequest;
use Modules\Reviews\Http\Requests\ReviewRequest;
use Modules\Reviews\Http\Resources\MyReviewResource;
use Modules\Reviews\Http\Resources\PublicReviewResource;
use Modules\Reviews\Services\ReviewService;

class ReviewController extends Controller
{
    public function __construct(private ReviewService $reviews) {}

    /**
     * List the reviews of an ad
     *
     * Open to visitors. The approved reviews of a public ad, newest first, paginated (`per_page` 1 to 100, default 15). Pending and rejected reviews never show. Each item: `ad_stars`, `advertiser_stars` (null when not given), `comment` (null when not given), `reviewer_name` (the first word of the reviewer's name only) and `created_at`. Only a public ad has a list: the same rule as `GET /ads/{ad}`.
     *
     * **Permission:** none (public).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `per_page` or `page` out of range.
     * - 404 `http.not_found`: no such ad, or it is not public.
     *
     * **Tests:** TC-E9-01-07, TC-E9-01-09, TC-E9-02-01.
     *
     * @errors validation.failed http.not_found
     */
    #[Response(200, 'A page of approved reviews (`meta` has `page`, `per_page`, `total`, `last_page`).')]
    public function index(PublicReviewListRequest $request, int $ad): JsonResponse
    {
        $page = $this->reviews->approved($ad, ApiResponse::perPage($request));

        return ApiResponse::success(PublicReviewResource::collection($page->items())->resolve(), ApiResponse::pageMeta($page));
    }

    /**
     * Review an ad
     *
     * The signed-in user rates the ad (`ad_stars`, 1 to 5, required), optionally its advertiser (`advertiser_stars`, 1 to 5) and leaves an optional plain text `comment` (up to 1000 characters). Only a user who pressed "show number" on this ad (at any time) may review it, never its owner, and only once. Live, expired and paused ads accept a review. The new review is `pending` and shows nowhere until an Admin approves it. No delete; edit it with `PUT /ads/{ad}/my-review`. No extra rate limit beyond the general API limit.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 422 `validation.failed`: stars missing or not 1 to 5, comment too long.
     * - 404 `http.not_found`: no such ad.
     * - 403 `reviews.own_ad`: the caller owns the ad.
     * - 403 `reviews.not_eligible`: the caller never pressed "show number" on this ad.
     * - 409 `ads.invalid_state`: the ad is suspended, deleted, pending or rejected.
     * - 409 `reviews.already_exists`: the caller already reviewed this ad; edit it instead.
     *
     * **Tests:** TC-E9-01-01 to TC-E9-01-07.
     *
     * @errors validation.failed http.not_found reviews.own_ad reviews.not_eligible ads.invalid_state reviews.already_exists
     */
    #[Response(201, 'The caller\'s review: `id`, `ad_id`, `ad_stars`, `advertiser_stars`, `comment`, `status` (`pending`), `rejection_reason` (null), `created_at`, `updated_at`.')]
    public function store(ReviewRequest $request, int $ad): JsonResponse
    {
        /** @var array{ad_stars: int, advertiser_stars?: int|null, comment?: string|null} $values */
        $values = $request->validated();

        return ApiResponse::success(new MyReviewResource($this->reviews->create($this->user($request)->id, $ad, $values)), status: 201);
    }

    /**
     * My review of an ad
     *
     * The caller's own review of this ad in any status (`pending`, `approved`, `rejected`), with the rejection reason that says what to change.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 404 `http.not_found`: the caller has no review of this ad.
     *
     * **Tests:** TC-E9-01-10.
     *
     * @errors http.not_found
     */
    #[Response(200, 'The caller\'s review: `id`, `ad_id`, `ad_stars`, `advertiser_stars`, `comment`, `status`, `rejection_reason`, `created_at`, `updated_at`.')]
    public function show(Request $request, int $ad): JsonResponse
    {
        return ApiResponse::success(new MyReviewResource($this->reviews->mine($this->user($request)->id, $ad)));
    }

    /**
     * Edit my review
     *
     * Replaces the whole review (an optional field left out is cleared) with the same rules as a new one. Any edit sends it back to `pending`: an approved review leaves the counts until approved again, a rejected one is resubmitted and loses its old reason, a pending one is updated in place. There is no delete.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 422 `validation.failed`: stars missing or not 1 to 5, comment too long.
     * - 404 `http.not_found`: the caller has no review of this ad.
     *
     * **Tests:** TC-E9-01-04, TC-E9-01-10, TC-E9-01-11.
     *
     * @errors validation.failed http.not_found
     */
    #[Response(200, 'The caller\'s review, `pending`.')]
    public function update(ReviewRequest $request, int $ad): JsonResponse
    {
        /** @var array{ad_stars: int, advertiser_stars?: int|null, comment?: string|null} $values */
        $values = $request->validated();

        return ApiResponse::success(new MyReviewResource($this->reviews->update($this->user($request)->id, $ad, $values)));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user('api');
    }
}
