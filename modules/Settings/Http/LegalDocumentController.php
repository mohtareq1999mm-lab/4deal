<?php

namespace Modules\Settings\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Settings\Http\Requests\SaveLegalDraftRequest;
use Modules\Settings\Http\Resources\LegalDocumentVersionResource;
use Modules\Settings\Services\LegalDocumentService;

class LegalDocumentController extends Controller
{
    public function __construct(private LegalDocumentService $documents) {}

    public function showPublished(string $type): JsonResponse
    {
        return ApiResponse::success(new LegalDocumentVersionResource($this->documents->published($type)));
    }

    public function show(string $type): JsonResponse
    {
        $overview = $this->documents->overview($type);

        return ApiResponse::success([
            'type' => $type,
            'published' => $overview['published'] ? (new LegalDocumentVersionResource($overview['published']))->resolve() : null,
            'draft' => $overview['draft'] ? (new LegalDocumentVersionResource($overview['draft']))->resolve() : null,
        ]);
    }

    public function saveDraft(SaveLegalDraftRequest $request, string $type): JsonResponse
    {
        return ApiResponse::success(new LegalDocumentVersionResource($this->documents->saveDraft($this->admin($request), $type, $request->validated('content'))));
    }

    public function publish(Request $request, string $type): JsonResponse
    {
        return ApiResponse::success(new LegalDocumentVersionResource($this->documents->publish($this->admin($request), $type)));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
