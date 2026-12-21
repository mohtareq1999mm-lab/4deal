<?php

namespace Modules\Reports\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\SuspensionMode;
use Modules\Ads\Http\Requests\SuspendAdRequest;
use Modules\Reports\Http\Requests\DismissReportRequest;
use Modules\Reports\Http\Requests\ReportQueueRequest;
use Modules\Reports\Http\Resources\AdminReportResource;
use Modules\Reports\Services\ReportHandlingService;

class AdminReportController extends Controller
{
    public function __construct(private ReportHandlingService $handling) {}

    /**
     * List the report queue
     *
     * Open reports first, then oldest first, paginated. Filter by `status` (`open`, `handled`), `reason_id` and `ad_id`. Each item: `id`, `ad` (`id`, `title`, `status`, `deleted`: the reports of a deleted ad stay until dismissed), `reason` (`id`, `name` with `ar` and `en`), `note`, `reporter` (`id`, `name`), `status`, `outcome` (`dismissed`, `ad_suspended` or null), `handled_by` (`id`, `name` or null), `admin_note`, `handled_at`, `created_at`, `updated_at`.
     *
     * **Permission:** `reports.handle` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: unknown `status`, a bad `reason_id` or `ad_id`, or `per_page` out of range.
     *
     * **Tests:** TC-E9-05-01, TC-E9-05-02, TC-E9-05-06, TC-E9-05-08.
     *
     * @errors validation.failed
     */
    #[Response(200, 'A page of reports (`meta` has `page`, `per_page`, `total`, `last_page`).')]
    public function index(ReportQueueRequest $request): JsonResponse
    {
        /** @var array{status?: string|null, reason_id?: int|null, ad_id?: int|null} $filters */
        $filters = $request->safe()->except(['per_page', 'page']);
        $page = $this->handling->queue($filters, ApiResponse::perPage($request));

        return ApiResponse::success(AdminReportResource::collection($page->items())->resolve(), ApiResponse::pageMeta($page));
    }

    /**
     * Dismiss a report
     *
     * An open report becomes `handled` with outcome `dismissed` and an optional Admin `note` (up to 1000 characters). The ad is not changed. Reports of a deleted ad are dismissed this way. Audited as `report.dismissed` (status change and outcome, the note as reason). The reporter gets no message.
     *
     * **Permission:** `reports.handle` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `note` over 1000 characters.
     * - 404 `http.not_found`: no such report.
     * - 409 `ads.invalid_state`: the report is already handled.
     *
     * **Tests:** TC-E9-05-03, TC-E9-05-05, TC-E9-05-06.
     *
     * @errors validation.failed http.not_found ads.invalid_state
     */
    #[Response(200, 'The report, `handled`, `dismissed`, as in the queue.')]
    public function dismiss(DismissReportRequest $request, int $report): JsonResponse
    {
        return ApiResponse::success(new AdminReportResource($this->handling->dismiss($this->admin($request), $report, $request->validated('note'))));
    }

    /**
     * Suspend the ad of a report
     *
     * Suspends the report's ad exactly as `POST /admin/ads/{ad}/suspend` does (E3-08): a `reason` (up to 1000 characters) the owner sees and a `mode` (`correction` or `final`); the owner gets an email and the suspension is audited as `ad.suspended`. Then every open report of that ad becomes `handled` with outcome `ad_suspended`, each audited as `report.ad_suspended` with the reason. If the ad cannot be suspended, no report changes. Reporters get no message.
     *
     * **Permission:** `reports.handle` and `ads.suspend` (Admin bearer token). Without `ads.suspend` this is 403; dismiss still works.
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `reason` missing or over 1000 characters, or `mode` not `correction` or `final`.
     * - 404 `http.not_found`: no such report, or its ad is deleted (dismiss those reports instead).
     * - 409 `ads.invalid_state`: the report is already handled, or the ad is not live or paused.
     *
     * **Tests:** TC-E9-05-04, TC-E9-05-05, TC-E9-05-06.
     *
     * @errors validation.failed http.not_found ads.invalid_state
     */
    #[Response(200, 'The report, `handled`, `ad_suspended`, as in the queue.')]
    public function suspendAd(SuspendAdRequest $request, int $report): JsonResponse
    {
        /** @var array{reason: string, mode: value-of<SuspensionMode>} $values */
        $values = $request->validated();

        return ApiResponse::success(new AdminReportResource($this->handling->suspendAd($this->admin($request), $report, $values['reason'], $values['mode'])));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
