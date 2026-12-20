<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Catalog\Http\Requests\CategoryImageRequest;
use Modules\Catalog\Http\Requests\HideCategoryRequest;
use Modules\Catalog\Http\Requests\MoveCategoryRequest;
use Modules\Catalog\Http\Requests\RenameCategoryRequest;
use Modules\Catalog\Http\Requests\ReorderCategoriesRequest;
use Modules\Catalog\Http\Requests\StoreCategoryRequest;
use Modules\Catalog\Http\Resources\CategoryResource;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryService;
use Modules\Catalog\Support\CatalogDocExamples;

class CategoryController extends Controller
{
    public function __construct(private CategoryService $categories) {}

    /**
     * List the category tree
     *
     * Every category with its children at every depth, hidden ones included. `is_hidden` says the Admin hid this category, `is_hidden_by_parent` says an ancestor is hidden, `is_restricted` is the restricted flag (also true under a restricted parent, which closes the subtree to free ads), and `can_hold_ads` is true only for a visible leaf under a main category (leaf rule: only leaf subcategories hold ads). `depth` is 1 for a main category. Names carry `ar` and `en` (`en` is null when missing). The tree is read from a cache that every write clears.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`, 403 `auth.forbidden`).
     *
     * **Tests:** TC-E2-01-01, TC-E2-01-12, TC-E2-01-13, TC-E2-01-16.
     */
    #[Response(200, 'The full tree, hidden categories included. `children` repeats this shape at every depth.', type: CatalogDocExamples::CATEGORY_TREE_TYPE, examples: [CatalogDocExamples::CATEGORY_TREE_OK])]
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->categories->tree());
    }

    /**
     * Add a category
     *
     * Multipart request. Without `parent_id` it is a main category (it also gets its system Images field); with it, a child of that category at any depth up to `catalog.max_depth` (no limit when the setting is null). Arabic name and `image` (JPG, PNG or WebP by content, up to 2 MB) are required, English name is optional. The new category goes last among its siblings. `restricted` (default false) makes it, and everything under it, closed to free ads (422 `catalog.category_not_postable`). Audited as `category.created`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `image` missing, not JPG/PNG/WebP, over 2 MB, or `parent_id` unknown.
     * - 422 `validation.arabic_required`: `name.ar` missing or without Arabic letters.
     * - 422 `catalog.max_depth_exceeded`: the new category would pass `catalog.max_depth`.
     * - 409 `catalog.category_has_ads`: the parent holds ads, so it cannot get subcategories.
     * - 500 `server.error`: the image file could not be stored.
     *
     * **Tests:** TC-E2-01-01, TC-E2-01-02, TC-E2-01-03, TC-E2-01-11, TC-E2-01-13, TC-E2-04-05, TC-E4-03-01.
     *
     * @errors validation.failed validation.arabic_required catalog.max_depth_exceeded catalog.category_has_ads server.error
     */
    #[Response(201, 'The new category (without children).', examples: [CatalogDocExamples::CATEGORY_OK])]
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create($this->admin($request), $request->validated('name'), $request->validated('parent_id'), $request->file('image'), $request->boolean('restricted'));

        return ApiResponse::success(new CategoryResource($category), status: 201);
    }

    /**
     * Rename a category
     *
     * Replaces the Arabic and English names (send both; an empty English name falls back to Arabic in public lists). Send `restricted` to change the restricted flag (it covers the subtree; missing keeps it). Parent, position, image and visibility do not change. Existing ads stay live. Audited as `category.updated`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.arabic_required`: `name.ar` missing or without Arabic letters.
     * - 422 `validation.failed`: `name` is not an object or a name is over 100 characters.
     * - 404 `http.not_found`: unknown category id.
     *
     * **Tests:** TC-E2-01-05, TC-E2-01-13, TC-E4-03-01, TC-E4-03-06.
     *
     * @errors validation.arabic_required
     */
    #[Response(200, 'The renamed category (without children).', examples: [CatalogDocExamples::CATEGORY_OK])]
    public function update(RenameCategoryRequest $request, Category $category): JsonResponse
    {
        return ApiResponse::success(new CategoryResource($this->categories->rename($this->admin($request), $category, $request->validated('name'), $request->has('restricted') ? $request->boolean('restricted') : null)));
    }

    /**
     * Replace a category image
     *
     * Multipart request with `image` (JPG, PNG or WebP by file content, up to 2 MB). The new file is stored first, then the old file is deleted; a failed delete of the old file is reported but the request still succeeds. Audited as `category.image_replaced`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `image` missing, wrong type by content, or over 2 MB.
     * - 404 `http.not_found`: unknown category id.
     * - 500 `server.error`: the new file could not be stored (the old image stays).
     *
     * **Tests:** TC-E2-01-03, TC-E2-01-05.
     *
     * @errors validation.failed server.error
     */
    #[Response(200, 'The category with its new `image_url`.', examples: [CatalogDocExamples::CATEGORY_OK])]
    public function image(CategoryImageRequest $request, Category $category): JsonResponse
    {
        return ApiResponse::success(new CategoryResource($this->categories->replaceImage($this->admin($request), $category, $request->file('image'))));
    }

    /**
     * Reorder categories
     *
     * `ids` must be exactly the ids of the current categories under `parent_id` (send `null` for main categories), in the new order. A missing, extra or foreign id is refused and nothing changes. Audited as `category.reordered`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `ids` is not exactly the current sibling list (`errors.ids`), or `parent_id` is unknown.
     *
     * **Tests:** TC-E2-01-06.
     *
     * @errors validation.failed
     */
    #[Response(200, 'Reordered. `data` is null and `message` is translated from `Accept-Language`.', examples: [CatalogDocExamples::CATEGORIES_REORDERED])]
    public function reorder(ReorderCategoriesRequest $request): JsonResponse
    {
        $this->categories->reorder($this->admin($request), $request->validated('parent_id'), $request->validated('ids'));

        return ApiResponse::message('categories_reordered');
    }

    /**
     * Move a category
     *
     * Moves the category with its whole subtree under `parent_id` (send `null` for the top, which makes it a main category). The category lands last among the new siblings; only its own parent changes, so links inside the subtree and the ads keep their categories. Moving to the current parent changes nothing. A category moved to the top gets (or reuses) its own system Images field; a main category moved under another uses the new main category's gallery configuration. Refused when the target is the category itself or inside its subtree, when the target holds ads, when a category with ads moves to the top, when the deepest category of the subtree would pass `catalog.max_depth`, and when a visible field of the moved subtree has the same Arabic label as a visible field of the new ancestors (the clashing labels come back in `errors.labels`). Audited as `category.moved`; the subtree-moved event fires once after commit.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `parent_id` missing or unknown.
     * - 422 `catalog.invalid_parent`: the target is the category itself or one of its descendants (a cycle).
     * - 422 `catalog.max_depth_exceeded`: target depth plus the subtree height passes `catalog.max_depth`.
     * - 422 `catalog.label_taken`: a visible field label of the subtree clashes with an ancestor field of the target; `errors.labels` lists the Arabic labels.
     * - 409 `catalog.category_has_ads`: the target holds ads, or the moved category holds ads and goes to the top.
     * - 404 `http.not_found`: unknown category id.
     *
     * **Tests:** TC-E2-01-08, TC-E2-01-19, TC-E2-01-20, TC-E2-01-21, TC-E2-01-22, TC-E2-01-23, TC-E2-01-24, TC-E2-01-25, TC-E2-01-26, TC-E2-04-07, TC-E2-04-09, TC-E2-05-05, TC-E2-05-08.
     *
     * @errors validation.failed catalog.invalid_parent catalog.category_has_ads catalog.max_depth_exceeded catalog.label_taken
     */
    #[Response(200, 'The moved category (without children).', examples: [CatalogDocExamples::CATEGORY_OK])]
    public function move(MoveCategoryRequest $request, Category $category): JsonResponse
    {
        return ApiResponse::success(new CategoryResource($this->categories->move($this->admin($request), $category, $request->validated('parent_id'))));
    }

    /**
     * Hide a category
     *
     * Hides the category and, by computation, everything under it (`is_hidden_by_parent` on the descendants; nothing is written to them). Hide writes nothing to ads, but visitors no longer see the ads under it: they leave search and their ad page and contact reveal answer 404 (Epic 7 D14); the owner still sees them in their own list and their time keeps running. No new ad can be posted in a hidden category. The public tree and the new-ad flow leave it out; the public form still answers with `can_hold_ads: false`. When live, unexpired ads sit under the category or below it, the first call answers 409 `catalog.hide_has_live_ads` with `meta.live_ads_count`; show the count to the Admin, then repeat the call with `confirm: true`. With no such ads it hides at once. Hiding an already hidden category changes and audits nothing. Audited as `category.hidden`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 409 `catalog.hide_has_live_ads`: live ads sit under the category and `confirm` is not true; `meta.live_ads_count` holds the count.
     * - 422 `validation.failed`: `confirm` is not a boolean.
     * - 404 `http.not_found`: unknown id.
     *
     * **Tests:** TC-E2-01-07, TC-E2-01-09, TC-E2-01-16, TC-E2-01-17, TC-E2-01-18, TC-E7-01-05.
     *
     * @errors catalog.hide_has_live_ads validation.failed http.not_found
     */
    #[Response(200, 'The category with `is_hidden: true`.', examples: [CatalogDocExamples::CATEGORY_HIDDEN_OK])]
    public function hide(HideCategoryRequest $request, Category $category): JsonResponse
    {
        return ApiResponse::success(new CategoryResource($this->categories->hide($this->admin($request), $category, $request->boolean('confirm'))));
    }

    /**
     * Show a category
     *
     * Puts a hidden category back in the public tree (its descendants are visible again unless hidden themselves). Showing a visible category changes and audits nothing. Audited as `category.shown`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (404 `http.not_found` for an unknown id).
     *
     * **Tests:** TC-E2-01-07.
     */
    #[Response(200, 'The category with `is_hidden: false`.', examples: [CatalogDocExamples::CATEGORY_OK])]
    public function show(Request $request, Category $category): JsonResponse
    {
        return ApiResponse::success(new CategoryResource($this->categories->show($this->admin($request), $category)));
    }

    /**
     * Remove a category
     *
     * Refused while the category has subcategories or holds ads (hide it instead). On success the row, its fields and options, and the image file are deleted; a failed image delete is reported but the request still succeeds. Audited as `category.removed`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 409 `catalog.category_has_children`: the category has subcategories.
     * - 409 `catalog.category_has_ads`: the category holds ads.
     * - 404 `http.not_found`: unknown category id.
     *
     * **Tests:** TC-E2-01-09, TC-E2-01-10.
     *
     * @errors catalog.category_has_children catalog.category_has_ads
     */
    #[Response(200, 'Removed. `data` is null and `message` is translated from `Accept-Language`.', examples: [CatalogDocExamples::CATEGORY_REMOVED])]
    public function destroy(Request $request, Category $category): JsonResponse
    {
        $this->categories->remove($this->admin($request), $category);

        return ApiResponse::message('category_removed');
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
