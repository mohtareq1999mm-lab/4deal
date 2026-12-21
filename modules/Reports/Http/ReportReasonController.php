<?php

namespace Modules\Reports\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Modules\Reports\Http\Resources\PublicReportReasonResource;
use Modules\Reports\Services\ReportReasonService;

class ReportReasonController extends Controller
{
    public function __construct(private ReportReasonService $reasons) {}

    /**
     * List report reasons
     *
     * The active reasons a user may pick when reporting an ad, ordered by the Admin's order. `name` is plain text in the request language (`Accept-Language`).
     *
     * **Permission:** public, no token needed.
     *
     * **Errors:** none besides the common rate limit (429 `http.too_many_requests`).
     *
     * **Tests:** TC-E9-04-01.
     */
    #[Response(200, 'Active reasons in order, each `id` and `name`.')]
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success(PublicReportReasonResource::collection($this->reasons->active()));
    }
}
