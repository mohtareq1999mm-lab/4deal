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

    /**
     * Show the published legal document
     *
     * Public. Latest published version of `terms` or `privacy`, in Arabic and English.
     */
    public function showPublished(string $type): JsonResponse
    {
        return ApiResponse::success(new LegalDocumentVersionResource($this->documents->published($type)));
    }

    /**
     * Show a legal document for editing
     *
     * The published version and the current draft of `terms` or `privacy`. Needs `settings.view`.
     */
    public function show(string $type): JsonResponse
    {
        $overview = $this->documents->overview($type);

        return ApiResponse::success([
            'type' => $type,
            'published' => $overview['published'] ? (new LegalDocumentVersionResource($overview['published']))->resolve() : null,
            'draft' => $overview['draft'] ? (new LegalDocumentVersionResource($overview['draft']))->resolve() : null,
        ]);
    }

    /**
     * Save a legal draft
     *
     * Saves the draft. Arabic text is required, English is optional (the Arabic text shows when it is missing). Audited. Needs `legal.edit`.
     *
     * @errors validation.arabic_required
     */
    public function saveDraft(SaveLegalDraftRequest $request, string $type): JsonResponse
    {
        return ApiResponse::success(new LegalDocumentVersionResource($this->documents->saveDraft($this->admin($request), $type, $request->validated('content'))));
    }

    /**
     * Publish a legal draft
     *
     * Publishes the draft as a new locked version. Without a draft it fails with `validation.failed`. Audited. Needs `legal.publish`.
     *
     * @errors validation.failed legal.version_locked
     */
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
