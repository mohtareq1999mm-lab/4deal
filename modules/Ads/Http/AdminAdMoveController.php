<?php

namespace Modules\Ads\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Ads\Http\Requests\MoveAdRequest;
use Modules\Ads\Http\Requests\StartMoveBatchRequest;
use Modules\Ads\Http\Resources\AdminAdDetailResource;
use Modules\Ads\Http\Resources\AdMoveBatchResource;
use Modules\Ads\Services\AdMoveService;

class AdminAdMoveController extends Controller
{
    public function __construct(private AdMoveService $moves) {}

    /**
     * Move an ad
     *
     * Changes the ad's category at once. The ad keeps its status, dates, gallery and open revision; values of fields that are not in the new form stay saved and hidden. The owner gets an email, the move is audited as `ad.moved` and `AdMoved` fires after commit. Moving an ad to the category it is in changes nothing.
     *
     * **Permission:** `ads.move` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `category_id` missing or unknown.
     * - 422 `catalog.category_not_postable`: the target is not a visible leaf subcategory.
     * - 404 `http.not_found`: no such ad.
     *
     * **Tests:** TC-E3-07-01, TC-E3-07-02, TC-E3-07-03, TC-E3-07-04, TC-E3-07-05, TC-E3-07-06.
     *
     * @errors validation.failed catalog.category_not_postable http.not_found
     */
    #[Response(200, 'The ad in its new category.')]
    public function move(MoveAdRequest $request, int $ad): JsonResponse
    {
        return ApiResponse::success(new AdminAdDetailResource($this->moves->move($this->admin($request), $ad, $request->integer('category_id'))));
    }

    /**
     * Start a batch move
     *
     * Moves a selection (`ad_ids`) or every ad of `source_category_id` that is not deleted (found when the job runs) to one target. The target is checked now and again for each ad. Answers 202 with the batch; read its progress with the batch endpoint.
     *
     * **Permission:** `ads.move` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: no selection and no source category, both together, an unknown category, or the source equal to the target.
     * - 422 `catalog.category_not_postable`: the target is not a visible leaf subcategory.
     *
     * **Tests:** TC-E3-07-09, TC-E3-07-10, TC-E3-07-11.
     *
     * @errors validation.failed catalog.category_not_postable
     */
    #[Response(202, 'The queued batch (`id`, `status`, `target_category`, `total`, `moved`, `failed`).')]
    public function startBatch(StartMoveBatchRequest $request): JsonResponse
    {
        $batch = $this->moves->startBatch(
            $this->admin($request),
            $request->integer('target_category_id'),
            $request->has('ad_ids') ? array_map('intval', $request->input('ad_ids')) : null,
            $request->has('source_category_id') ? $request->integer('source_category_id') : null,
        );

        return ApiResponse::success(new AdMoveBatchResource($batch), status: 202);
    }

    /**
     * Show a batch move
     *
     * Status (`queued`, `running`, `done`, `failed`), the target, the number of ads found (`total`) and moved, and the ads that failed with their error code.
     *
     * **Permission:** `ads.move` (Admin bearer token).
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such batch.
     *
     * **Tests:** TC-E3-07-09.
     *
     * @errors http.not_found
     */
    #[Response(200, 'The batch with its progress and failures.')]
    public function showBatch(int $batch): JsonResponse
    {
        return ApiResponse::success(new AdMoveBatchResource($this->moves->batch($batch)));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
