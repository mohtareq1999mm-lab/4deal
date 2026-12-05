<?php

namespace Modules\Audit\Http;

use App\Support\Api\ApiResponse;
use App\Support\Time\BusinessTime;
use Illuminate\Http\JsonResponse;
use Modules\Audit\Http\Requests\AuditLogIndexRequest;
use Modules\Audit\Http\Resources\AuditEntryResource;
use Modules\Audit\Models\AuditEntry;

class AuditLogController
{
    public function index(AuditLogIndexRequest $request, BusinessTime $time): JsonResponse
    {
        $filters = $request->validated();

        $entries = AuditEntry::query()
            ->when($filters['actor'] ?? null, fn ($q, $actor) => $q->where('actor_id', $actor))
            ->when($filters['action'] ?? null, fn ($q, $action) => $q->where('event', $action))
            ->when($filters['target_type'] ?? null, fn ($q, $type) => $q->where('subject_type', $type))
            ->when($filters['target_id'] ?? null, fn ($q, $id) => $q->where('subject_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', $time->fromCairoDate($from)[0]->utc()))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', $time->fromCairoDate($to)[1]->utc()))
            ->latest('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::success(
            AuditEntryResource::collection($entries->getCollection())->resolve(),
            ['page' => $entries->currentPage(), 'per_page' => $entries->perPage(), 'total' => $entries->total(), 'last_page' => $entries->lastPage()],
        );
    }
}
