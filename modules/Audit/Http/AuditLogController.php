<?php

namespace Modules\Audit\Http;

use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Modules\Audit\Http\Requests\AuditLogIndexRequest;
use Modules\Audit\Http\Resources\AuditEntryResource;
use Modules\Audit\Services\AuditLogService;

class AuditLogController
{
    /**
     * List audit entries
     *
     * Read-only, newest first, paginated. Filter by actor id, action, target type and id, and a Cairo date range (`Y-m-d`). Needs `audit.view`.
     */
    #[QueryParameter('page', description: 'Page number, starting at 1.', type: 'integer', default: 1)]
    #[QueryParameter('per_page', description: 'Items per page, 1 to 100.', type: 'integer', default: 15)]
    public function index(AuditLogIndexRequest $request, AuditLogService $log): JsonResponse
    {
        $entries = $log->list($request->validated(), ApiResponse::perPage($request));

        return ApiResponse::success(
            AuditEntryResource::collection($entries->getCollection()),
            ['page' => $entries->currentPage(), 'per_page' => $entries->perPage(), 'total' => $entries->total(), 'last_page' => $entries->lastPage()],
        );
    }
}
