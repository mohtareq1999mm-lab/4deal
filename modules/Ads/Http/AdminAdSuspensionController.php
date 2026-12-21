<?php

namespace Modules\Ads\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Ads\Http\Concerns\ResolvesSignedInActor;
use Modules\Ads\Http\Requests\SuspendAdRequest;
use Modules\Ads\Http\Resources\AdminAdDetailResource;
use Modules\Ads\Services\SuspensionService;

class AdminAdSuspensionController extends Controller
{
    use ResolvesSignedInActor;

    public function __construct(private SuspensionService $suspensions) {}

    /**
     * Suspend an ad
     *
     * Suspends a live or paused ad with a `reason` (up to 1000 characters) the owner sees, and a `mode`: `correction` lets the owner send up to 3 corrections for review (the third rejected one makes the suspension `final`), `final` leaves the owner with the ad and the reason. The ad's previous status is kept, the open revision is cancelled, the slot is not returned and the clock keeps running. The owner gets an email, the action is audited as `ad.suspended` and `AdSuspended` fires after commit. Every open report of the ad is then closed with outcome `ad_suspended` (Epic 9 D26).
     *
     * **Permission:** `ads.suspend` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `reason` missing or over 1000 characters, or `mode` not `correction` or `final`.
     * - 409 `ads.invalid_state`: the ad is not live or paused.
     * - 404 `http.not_found`: no such ad.
     *
     * **Tests:** TC-E3-08-01, TC-E3-08-02, TC-E3-08-03, TC-E3-08-11, Epic 9 D26.
     *
     * @errors validation.failed ads.invalid_state http.not_found
     */
    #[Response(200, 'The suspended ad (`suspension` has `mode`, `reason`, `corrections_left`).')]
    public function suspend(SuspendAdRequest $request, int $ad): JsonResponse
    {
        return ApiResponse::success(new AdminAdDetailResource($this->suspensions->suspend($this->admin($request), $ad, $request->validated('reason'), $request->validated('mode'))));
    }

    /**
     * Reinstate an ad
     *
     * Lifts a suspension: the ad returns to its status before the suspension, or to `expired` when its `expires_at` has passed. A waiting correction is cancelled. The slot is not returned and the lost days are not given back. The owner gets an email, the action is audited as `ad.reinstated` and `AdReinstated` fires after commit. Only an Admin with this permission can do it.
     *
     * **Permission:** `ads.suspend` (Admin bearer token).
     *
     * **Errors**
     *
     * - 409 `ads.invalid_state`: the ad is not suspended.
     * - 404 `http.not_found`: no such ad.
     *
     * **Tests:** TC-E3-08-04, TC-E3-08-05, TC-E3-08-06, TC-E3-08-07, TC-E3-08-11.
     *
     * @errors ads.invalid_state http.not_found
     */
    #[Response(200, 'The reinstated ad.')]
    public function reinstate(Request $request, int $ad): JsonResponse
    {
        return ApiResponse::success(new AdminAdDetailResource($this->suspensions->reinstate($this->admin($request), $ad)));
    }
}
