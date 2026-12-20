<?php

namespace Modules\Ads\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ads\Http\Concerns\ResolvesSignedInActor;
use Modules\Ads\Http\Requests\ReorderHomePlacementsRequest;
use Modules\Ads\Http\Requests\SaveHomePlacementRequest;
use Modules\Ads\Http\Resources\HomePlacementResource;
use Modules\Ads\Models\Ad;
use Modules\Ads\Services\HomePlacementService;

class AdminHomePlacementController extends Controller
{
    use ResolvesSignedInActor;

    public function __construct(private HomePlacementService $placements) {}

    /**
     * List ads that can be placed on the home slider
     *
     * The ads the Admin may place: nominated by their owner (the home page switch), live, visible, in a running subscription whose package allows the home page, and not already placed. Free ads and ads not nominated are not listed; place them with `is_override`.
     *
     * **Permission:** `placements.manage` (Admin bearer token).
     *
     * **Errors:** 401 `auth.unauthenticated`, 403 `authz.forbidden`.
     *
     * **Tests:** TC-E8-04-02.
     */
    #[Response(200, 'The ads under `ads` (`id`, `title`, `subscription_id`).')]
    public function eligible(): JsonResponse
    {
        return ApiResponse::success(['ads' => $this->placements->eligible()->map(fn (Ad $ad): array => ['id' => $ad->id, 'title' => $ad->title, 'subscription_id' => $ad->subscription_id])->all()]);
    }

    /**
     * List home slider placements
     *
     * The current placements in slider order (lowest `position` first, newest first until reordered): not ended and not past their end hour. Hours are Cairo time (`2026-12-25T14:00`).
     *
     * **Permission:** `placements.manage` (Admin bearer token).
     *
     * **Errors:** 401 `auth.unauthenticated`, 403 `authz.forbidden`.
     *
     * **Tests:** TC-E8-04-03, TC-E8-04-07.
     */
    #[Response(200, 'The placements under `placements`.')]
    public function index(): JsonResponse
    {
        return ApiResponse::success(['placements' => HomePlacementResource::collection($this->placements->list())->resolve()]);
    }

    /**
     * Place an ad on the home slider
     *
     * Places a nominated paid ad with a start and an end to the hour (Cairo time). A paid placement ends when its subscription ends, even if its end hour is later. With `is_override` the Admin places any live visible ad, a free one included; an override ends only at its end hour and does not count against a package's number. An ad has one current placement. The ad shows only while it is live and visible; its time keeps running while it is paused. A new placement goes first. Audited as `home_placement.created` or `home_placement.override_created`; the home cache is cleared.
     *
     * **Permission:** `placements.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such ad.
     * - 409 `ads.invalid_state`: the ad is not live and visible; without `is_override` it is not nominated or not in a running subscription whose package allows the home page; or it already has a current placement.
     * - 422 `validation.failed`: a missing or bad hour (minutes must be `00`), the end is not after the start, or the end is already past.
     *
     * **Tests:** TC-E8-04-03, TC-E8-04-04, TC-E8-05-01, TC-E8-05-04, TC-E8-05-05.
     *
     * @errors validation.failed ads.invalid_state http.not_found
     */
    #[Response(201, 'The placement.')]
    public function store(SaveHomePlacementRequest $request): JsonResponse
    {
        $placement = $this->placements->create($this->admin($request), (int) $request->validated('ad_id'), $request->validated('starts_at'), $request->validated('ends_at'), $request->boolean('is_override'));

        return ApiResponse::success((new HomePlacementResource($placement))->resolve(), status: 201);
    }

    /**
     * Change a placement's hours
     *
     * Changes `starts_at` and/or `ends_at` (Cairo hours) of a placement that has not ended. Audited as `home_placement.updated`.
     *
     * **Permission:** `placements.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such placement.
     * - 409 `ads.invalid_state`: the placement has ended.
     * - 422 `validation.failed`: a bad hour, the end is not after the start, or the end is already past.
     *
     * **Tests:** TC-E8-04-10.
     *
     * @errors validation.failed ads.invalid_state http.not_found
     */
    #[Response(200, 'The placement.')]
    public function update(SaveHomePlacementRequest $request, int $placement): JsonResponse
    {
        return ApiResponse::success((new HomePlacementResource($this->placements->update($this->admin($request), $placement, $request->validated())))->resolve());
    }

    /**
     * End a placement now
     *
     * Ends the placement at once; the ad leaves the slider. Audited as `home_placement.ended`.
     *
     * **Permission:** `placements.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such placement.
     * - 409 `ads.invalid_state`: the placement has already ended.
     *
     * **Tests:** TC-E8-04-10.
     *
     * @errors ads.invalid_state http.not_found
     */
    #[Response(200, 'Ended. `data` is null and `message` is translated from `Accept-Language`.')]
    public function destroy(Request $request, int $placement): JsonResponse
    {
        $this->placements->end($this->admin($request), $placement);

        return ApiResponse::message('home_placement_ended');
    }

    /**
     * Reorder the home slider
     *
     * Sets the slider order. `ids` must hold every current placement exactly once. Audited as `home_placement.reordered` with the old and new order.
     *
     * **Permission:** `placements.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `ids` missing or not a list of ids.
     * - 409 `ads.invalid_state`: `ids` does not match the current placements.
     *
     * **Tests:** TC-E8-04-07, TC-E8-04-10.
     *
     * @errors validation.failed ads.invalid_state
     */
    #[Response(200, 'The placements in the new order under `placements`.')]
    public function reorder(ReorderHomePlacementsRequest $request): JsonResponse
    {
        $placements = $this->placements->reorder($this->admin($request), array_map('intval', $request->validated('ids')));

        return ApiResponse::success(['placements' => HomePlacementResource::collection($placements)->resolve()]);
    }
}
