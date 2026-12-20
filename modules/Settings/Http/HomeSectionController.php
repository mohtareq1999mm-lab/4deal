<?php

namespace Modules\Settings\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Settings\Http\Requests\CreateBannerUploadRequest;
use Modules\Settings\Http\Requests\ReorderHomeSectionsRequest;
use Modules\Settings\Http\Requests\SaveHomeSectionRequest;
use Modules\Settings\Http\Resources\HomeSectionResource;
use Modules\Settings\Services\HomePageService;
use Modules\Settings\Services\HomeSectionService;

class HomeSectionController extends Controller
{
    public function __construct(private HomeSectionService $sections, private HomePageService $page) {}

    /**
     * Show the public home page
     *
     * No login. The visible sections in order (not hidden, inside their period), with their content in the request language (`Accept-Language`, Arabic when the English text is missing). Types: `banner` (`image_url`, `link`, `alt`), `categories` (`categories`: id, name, image), `ads_slider` (`title`, `ads`, filled by the home placements) and `text` (`markdown` and the safe `html`). Cached, cleared at every Admin change and after 5 minutes at most.
     *
     * **Permission:** public, no token needed.
     *
     * **Errors:** none besides the common rate limit (429 `http.too_many_requests`).
     *
     * **Tests:** TC-E8-03-04, TC-E8-03-05, TC-E8-03-06, TC-E8-03-07, TC-E8-03-08.
     */
    #[Response(200, 'The visible sections in order under `sections`.')]
    public function home(): JsonResponse
    {
        return ApiResponse::success(['sections' => $this->page->sections(app()->getLocale())]);
    }

    /**
     * List home sections
     *
     * Every section, hidden or out of period too, in page order.
     *
     * **Permission:** `home.edit` (Admin bearer token).
     *
     * **Errors:** 401 `auth.unauthenticated`, 403 `authz.forbidden`.
     *
     * **Tests:** TC-E8-03-01, TC-E8-03-03.
     */
    #[Response(200, 'The sections under `sections`.')]
    public function index(): JsonResponse
    {
        return ApiResponse::success(['sections' => HomeSectionResource::collection($this->sections->list())->resolve()]);
    }

    /**
     * Add a home section
     *
     * Types: `banner` (`upload_id` from the banner upload, optional `link`, `content.ar` and optional `content.en` as alt text), `categories` (`category_ids`, main categories in the order to show), `ads_slider` (`content` is its title; only one such section may exist) and `text` (`content` is Markdown; raw HTML is removed when shown). Arabic text is required, English is optional. The section goes last; `starts_at` and `ends_at` are Cairo hours (`2026-12-25T14:00`). Audited as `home.section_created`.
     *
     * **Permission:** `home.edit` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: a bad field, an unknown or non-main category, a second paid ads slider (`errors.type`), or an end not after the start.
     * - 422 `validation.arabic_required`: no Arabic text.
     * - 422 `media.invalid_upload`: the banner file is missing, not yours, already used or not a real image.
     *
     * **Tests:** TC-E8-03-01, TC-E8-03-02, TC-E8-03-06, TC-E8-03-09.
     *
     * @errors validation.failed validation.arabic_required media.invalid_upload
     */
    #[Response(201, 'The new section.')]
    public function store(SaveHomeSectionRequest $request): JsonResponse
    {
        return ApiResponse::success(new HomeSectionResource($this->sections->create($this->admin($request), $request->validated())), status: 201);
    }

    /**
     * Edit a home section
     *
     * Changes only the fields sent (hide with `is_hidden`, set the period, change the text, the banner, the link or the categories). The type never changes. A replaced banner file is deleted. Audited as `home.section_updated`.
     *
     * **Permission:** `home.edit` (Admin bearer token).
     *
     * **Errors:** as adding a section, and 404 `http.not_found` for an unknown section.
     *
     * **Tests:** TC-E8-03-01, TC-E8-03-04, TC-E8-03-07, TC-E8-03-09.
     *
     * @errors validation.failed validation.arabic_required media.invalid_upload http.not_found
     */
    #[Response(200, 'The section after the change.')]
    public function update(SaveHomeSectionRequest $request, int $section): JsonResponse
    {
        return ApiResponse::success(new HomeSectionResource($this->sections->update($this->admin($request), $section, $request->validated())));
    }

    /**
     * Delete a home section
     *
     * Deletes the section and its banner file. Audited as `home.section_deleted`.
     *
     * **Permission:** `home.edit` (Admin bearer token).
     *
     * **Errors:** 404 `http.not_found`.
     *
     * **Tests:** TC-E8-03-01, TC-E8-03-09.
     *
     * @errors http.not_found
     */
    #[Response(200, 'Deleted. `data` is null and `message` is translated from `Accept-Language`.')]
    public function destroy(Request $request, int $section): JsonResponse
    {
        $this->sections->delete($this->admin($request), $section);

        return ApiResponse::message('home_section_deleted');
    }

    /**
     * Reorder home sections
     *
     * Send every section id once, in the order the page shows them. Audited as `home.sections_reordered`.
     *
     * **Permission:** `home.edit` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `order` is missing or not a list of ids.
     * - 409 `ads.invalid_state`: the list is not exactly the current sections.
     *
     * **Tests:** TC-E8-03-01, TC-E8-03-04, TC-E8-03-09.
     *
     * @errors validation.failed ads.invalid_state
     */
    #[Response(200, 'The sections in the new order under `sections`.')]
    public function reorder(ReorderHomeSectionsRequest $request): JsonResponse
    {
        return ApiResponse::success(['sections' => HomeSectionResource::collection($this->sections->reorder($this->admin($request), $request->validated('order')))->resolve()]);
    }

    /**
     * Get a banner upload URL
     *
     * Send the image `size` in bytes and `mime` (JPG, PNG or WebP, within the image limits of the settings). Returns an `upload_id` and a presigned `PUT` URL valid for 10 minutes: send the raw bytes with the returned `headers`, then create or edit a banner section with the `upload_id`. The file is checked when the section is saved (yours, not used, stored, a real image). A file not used within 24 hours is deleted.
     *
     * **Permission:** `home.edit` (Admin bearer token).
     *
     * **Errors:** 422 `validation.failed`: a size over the limit or a format that is not allowed.
     *
     * **Tests:** TC-E8-03-01, TC-E8-03-03.
     *
     * @errors validation.failed
     */
    #[Response(200, 'The `upload_id`, `method` (PUT), `url`, `headers` and `expires_at`.')]
    public function bannerUpload(CreateBannerUploadRequest $request): JsonResponse
    {
        return ApiResponse::success($this->sections->issueBannerUpload($this->admin($request), $request->validated()));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
