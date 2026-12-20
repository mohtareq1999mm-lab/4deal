<?php

namespace Modules\Settings\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Settings\Http\Requests\SaveStaticPageDraftRequest;
use Modules\Settings\Services\StaticPageService;

class StaticPageController extends Controller
{
    public function __construct(private StaticPageService $pages) {}

    /**
     * Show a published static page
     *
     * No login. The published copy of `about`, `contact` or `faq` in the request language (`Accept-Language`, Arabic when the English text is missing): the Markdown and the safe HTML (raw HTML and unsafe links are removed). A draft never shows.
     *
     * **Permission:** public, no token needed.
     *
     * **Errors:** 404 `http.not_found` for an unknown key or a page never published.
     *
     * **Tests:** TC-E8-07-02, TC-E8-07-04, TC-E8-07-05.
     *
     * @errors http.not_found
     */
    #[Response(200, 'The page: `key`, `markdown`, `html`, `published_at`.')]
    public function showPublished(string $key): JsonResponse
    {
        return ApiResponse::success($this->pages->published($key, app()->getLocale()));
    }

    /**
     * List the pages
     *
     * The five pages the Admin manages: About, Contact and FAQ (`kind: page`) and Terms and Privacy (`kind: legal`, versioned, edited under `legal-documents`).
     *
     * **Permission:** `pages.edit` or `pages.publish` (Admin bearer token).
     *
     * **Errors:** 401 `auth.unauthenticated`, 403 `authz.forbidden`.
     *
     * **Tests:** TC-E8-07-06.
     */
    #[Response(200, 'The pages under `pages`.')]
    public function index(): JsonResponse
    {
        return ApiResponse::success(['pages' => $this->pages->list()]);
    }

    /**
     * Show a page for editing
     *
     * The draft and the published copy (`ar` and `en`) of `about`, `contact` or `faq`; either is `null` when there is none.
     *
     * **Permission:** `pages.edit` or `pages.publish` (Admin bearer token).
     *
     * **Errors:** 401 `auth.unauthenticated`, 403 `authz.forbidden`, 404 `http.not_found` for an unknown key.
     *
     * **Tests:** TC-E8-07-01, TC-E8-07-02.
     *
     * @errors http.not_found
     */
    public function show(string $key): JsonResponse
    {
        return ApiResponse::success($this->pages->show($key));
    }

    /**
     * Save a page draft
     *
     * Saves the draft Markdown. Arabic is required, English is optional (the Arabic text shows when it is missing). Audited as `page.draft_saved`.
     *
     * **Permission:** `pages.edit` (Admin bearer token).
     *
     * **Errors:** 401 `auth.unauthenticated`, 403 `authz.forbidden`, 404 `http.not_found`, 422 `validation.arabic_required`.
     *
     * **Tests:** TC-E8-07-01, TC-E8-07-03.
     *
     * @errors validation.arabic_required http.not_found
     */
    public function saveDraft(SaveStaticPageDraftRequest $request, string $key): JsonResponse
    {
        return ApiResponse::success($this->pages->saveDraft($this->admin($request), $key, $request->validated('content')));
    }

    /**
     * Publish a page draft
     *
     * Replaces the published copy with the draft. Without a draft it fails with `validation.failed`. Audited as `page.published`.
     *
     * **Permission:** `pages.publish` (Admin bearer token).
     *
     * **Errors:** 401 `auth.unauthenticated`, 403 `authz.forbidden`, 404 `http.not_found`, 422 `validation.failed`.
     *
     * **Tests:** TC-E8-07-01, TC-E8-07-03, TC-E8-07-10.
     *
     * @errors validation.failed http.not_found
     */
    public function publish(Request $request, string $key): JsonResponse
    {
        return ApiResponse::success($this->pages->publish($this->admin($request), $key));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
