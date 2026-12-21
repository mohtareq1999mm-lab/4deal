<?php

namespace Modules\Reports\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Reports\Http\Requests\ReportReasonRequest;
use Modules\Reports\Http\Resources\ReportReasonResource;
use Modules\Reports\Models\ReportReason;
use Modules\Reports\Services\ReportReasonService;

class AdminReportReasonController extends Controller
{
    public function __construct(private ReportReasonService $reasons) {}

    /**
     * List report reasons
     *
     * Every report reason, inactive ones included, ordered by `position` then id. Each item: `id`, `name` (`ar`, `en`), `position`, `is_active`.
     *
     * **Permission:** `report_reasons.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`, 403 `auth.forbidden`).
     *
     * **Tests:** TC-E9-04-01, TC-E9-04-10.
     */
    #[Response(200, 'All report reasons.')]
    public function index(): JsonResponse
    {
        return ApiResponse::success(ReportReasonResource::collection($this->reasons->all()));
    }

    /**
     * Create a report reason
     *
     * A reason users pick when they report an ad: Arabic and English names and a sort order. It starts active unless `is_active` is false. Audited as `report_reason.created`.
     *
     * **Permission:** `report_reasons.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: a name missing or longer than 100 characters, `position` not 0 to 65535.
     * - 422 `validation.arabic_required`: `name.ar` missing or without Arabic letters.
     *
     * **Tests:** TC-E9-04-01, TC-E9-04-10.
     *
     * @errors validation.failed validation.arabic_required
     */
    #[Response(201, 'The new reason: `id`, `name` (`ar`, `en`), `position`, `is_active`.')]
    public function store(ReportReasonRequest $request): JsonResponse
    {
        /** @var array{name: array{ar: string, en: string}, position: int, is_active?: bool} $values */
        $values = $request->validated();

        return ApiResponse::success(new ReportReasonResource($this->reasons->create($this->admin($request), $values)), status: 201);
    }

    /**
     * Edit or deactivate a report reason
     *
     * Replaces both names and the order; `is_active` false deactivates the reason (users no longer see it), true activates it again. A reason is never deleted, so reports that used it keep it. Audited as `report_reason.updated` with the changed fields only.
     *
     * **Permission:** `report_reasons.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: same rules as creating a reason.
     * - 422 `validation.arabic_required`: `name.ar` missing or without Arabic letters.
     * - 404 `http.not_found`: unknown reason id.
     *
     * **Tests:** TC-E9-04-01, TC-E9-04-02, TC-E9-04-10.
     *
     * @errors validation.failed validation.arabic_required http.not_found
     */
    #[Response(200, 'The edited reason.')]
    public function update(ReportReasonRequest $request, ReportReason $reason): JsonResponse
    {
        /** @var array{name: array{ar: string, en: string}, position: int, is_active?: bool} $values */
        $values = $request->validated();

        return ApiResponse::success(new ReportReasonResource($this->reasons->update($this->admin($request), $reason, $values)));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
