<?php

namespace Modules\Settings\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Settings\Actions\PublishLegalDocument;
use Modules\Settings\Actions\SaveLegalDraft;
use Modules\Settings\Http\Requests\SaveLegalDraftRequest;
use Modules\Settings\Models\LegalDocument;
use Modules\Settings\Models\LegalDocumentVersion;

class LegalDocumentController extends Controller
{
    public function showPublished(string $type): JsonResponse
    {
        $version = LegalDocument::where('type', $type)->firstOrFail()
            ->versions()->where('status', 'published')->orderByDesc('number')->firstOrFail();

        return ApiResponse::success($this->present($version));
    }

    public function show(string $type): JsonResponse
    {
        $versions = LegalDocument::where('type', $type)->firstOrFail()->versions();
        $published = (clone $versions)->where('status', 'published')->orderByDesc('number')->first();
        $draft = $versions->where('status', 'draft')->first();

        return ApiResponse::success([
            'type' => $type,
            'published' => $published ? $this->present($published) : null,
            'draft' => $draft ? $this->present($draft) : null,
        ]);
    }

    public function saveDraft(SaveLegalDraftRequest $request, string $type, SaveLegalDraft $action): JsonResponse
    {
        return ApiResponse::success($this->present($action->handle($this->admin($request), $type, $request->validated('content'))));
    }

    public function publish(Request $request, string $type, PublishLegalDocument $action): JsonResponse
    {
        return ApiResponse::success($this->present($action->handle($this->admin($request), $type)));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(LegalDocumentVersion $version): array
    {
        return [
            'number' => $version->number,
            'status' => $version->status,
            'content' => ['ar' => $version->getTranslation('content', 'ar'), 'en' => $version->getTranslation('content', 'en')],
            'published_at' => $version->published_at,
        ];
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
