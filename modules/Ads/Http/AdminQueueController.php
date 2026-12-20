<?php

namespace Modules\Ads\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ads\Http\Concerns\ResolvesSignedInActor;
use Modules\Ads\Http\Requests\ReorderQueueRequest;
use Modules\Ads\Http\Resources\AdQueueResource;
use Modules\Ads\Services\AdQueueControlService;

class AdminQueueController extends Controller
{
    use ResolvesSignedInActor;

    public function __construct(private AdQueueControlService $queues) {}

    /**
     * Show a category's queue
     *
     * The category-top queue of a leaf category: the pinned ads in the Admin's order, then the rotating queue in its current order, when the current turn started and ends, and `turn_hours`, the value of the setting `turn_hours_setting` (change it in the settings; a change applies from the next turn).
     *
     * **Permission:** `placements.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such category, or it has subcategories.
     *
     * **Tests:** TC-E8-02-01, TC-E8-02-02.
     *
     * @errors http.not_found
     */
    #[Response(200, 'The queue (`pinned`, `queue`, `turn_started_at`, `turn_ends_at`, `turn_hours`, `turn_hours_setting`).')]
    public function show(int $category): JsonResponse
    {
        return ApiResponse::success(new AdQueueResource($this->queues->view($category)));
    }

    /**
     * Pin an ad
     *
     * Pins an ad that is in this category's queue at the end of the pinned block. Pinned ads stay first, in the Admin's order, and skip the rotation; there is no limit. The turn that is running is not restarted. The change is audited as `queue.pinned` with the old and new order and the ad is reindexed.
     *
     * **Permission:** `placements.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 409 `ads.invalid_state`: the ad is not in this category's queue.
     * - 404 `http.not_found`: no such category or ad.
     *
     * **Tests:** TC-E8-02-03, TC-E8-02-04, TC-E8-02-07.
     *
     * @errors ads.invalid_state http.not_found
     */
    #[Response(200, 'The queue after the change.')]
    public function pin(Request $request, int $category, int $ad): JsonResponse
    {
        $this->queues->pin($this->admin($request), $category, $ad);

        return ApiResponse::success(new AdQueueResource($this->queues->view($category)));
    }

    /**
     * Unpin an ad
     *
     * Takes an ad out of the pinned block; it goes back to its place in the rotating queue. The turn that is running is not restarted. Audited as `queue.unpinned`.
     *
     * **Permission:** `placements.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 409 `ads.invalid_state`: the ad is not in this category's queue.
     * - 404 `http.not_found`: no such category or ad.
     *
     * **Tests:** TC-E8-02-07.
     *
     * @errors ads.invalid_state http.not_found
     */
    #[Response(200, 'The queue after the change.')]
    public function unpin(Request $request, int $category, int $ad): JsonResponse
    {
        $this->queues->unpin($this->admin($request), $category, $ad);

        return ApiResponse::success(new AdQueueResource($this->queues->view($category)));
    }

    /**
     * Reorder a queue
     *
     * Sets the order of the pinned block (`pinned`) and of the rotating queue (`queue`). Each list must hold exactly the ads now in it. The turn that is running is not restarted (`turn_ends_at` stays). Audited as `queue.reordered` with the old and new order; the ads are reindexed.
     *
     * **Permission:** `placements.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `pinned` or `queue` missing or not a list of ad ids.
     * - 409 `ads.invalid_state`: a list does not match the ads now in the pinned block or the queue.
     * - 404 `http.not_found`: no such category.
     *
     * **Tests:** TC-E8-02-05, TC-E8-02-07.
     *
     * @errors validation.failed ads.invalid_state http.not_found
     */
    #[Response(200, 'The queue after the change.')]
    public function reorder(ReorderQueueRequest $request, int $category): JsonResponse
    {
        $this->queues->reorder($this->admin($request), $category, array_map('intval', $request->validated('pinned')), array_map('intval', $request->validated('queue')));

        return ApiResponse::success(new AdQueueResource($this->queues->view($category)));
    }
}
