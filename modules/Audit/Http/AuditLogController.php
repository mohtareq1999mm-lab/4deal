<?php

namespace Modules\Audit\Http;

use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Audit\Http\Requests\AuditLogIndexRequest;
use Modules\Audit\Http\Resources\AuditEntryResource;
use Modules\Audit\Services\AuditLogService;

class AuditLogController
{
    public function index(AuditLogIndexRequest $request, AuditLogService $log): JsonResponse
    {
        $entries = $log->list($request->validated(), ApiResponse::perPage($request));

        return ApiResponse::success(
            AuditEntryResource::collection($entries->getCollection())->resolve(),
            ['page' => $entries->currentPage(), 'per_page' => $entries->perPage(), 'total' => $entries->total(), 'last_page' => $entries->lastPage()],
        );
    }
}
