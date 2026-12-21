<?php

namespace Modules\Reports\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Models\User;
use Modules\Reports\Http\Requests\ReportRequest;
use Modules\Reports\Http\Resources\MyReportResource;
use Modules\Reports\Services\ReportService;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    /**
     * Report an ad
     *
     * The signed-in user reports a public ad with an active `reason_id` (from `GET /report-reasons`) and an optional plain text `note` (up to 1000 characters). The report is `open` until an Admin handles it; after that the user may report the same ad again. Reports never change the ad, however many there are. Limited to 10 reports per user per hour.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 422 `validation.failed`: reason missing, unknown or inactive; note too long.
     * - 404 `http.not_found`: no such ad, or it is not public (the same rule as `GET /ads/{ad}`).
     * - 403 `reports.own_ad`: the caller owns the ad.
     * - 409 `reports.already_open`: the caller already has an open report on this ad.
     * - 429 `http.too_many_requests`: more than 10 reports in an hour.
     *
     * **Tests:** TC-E9-04-03 to TC-E9-04-09.
     *
     * @errors validation.failed http.not_found reports.own_ad reports.already_open http.too_many_requests
     */
    #[Response(201, 'The caller\'s report: `id`, `ad_id`, `reason_id`, `note`, `status` (`open`), `created_at`.')]
    public function store(ReportRequest $request, int $ad): JsonResponse
    {
        /** @var array{reason_id: int, note?: string|null} $values */
        $values = $request->validated();

        return ApiResponse::success(new MyReportResource($this->reports->create($this->user($request)->id, $ad, $values)), status: 201);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user('api');
    }
}
