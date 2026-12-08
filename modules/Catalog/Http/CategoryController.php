<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Catalog\Http\Requests\CategoryImageRequest;
use Modules\Catalog\Http\Requests\MoveCategoryRequest;
use Modules\Catalog\Http\Requests\RenameCategoryRequest;
use Modules\Catalog\Http\Requests\ReorderCategoriesRequest;
use Modules\Catalog\Http\Requests\StoreCategoryRequest;
use Modules\Catalog\Http\Resources\CategoryResource;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryService;

class CategoryController extends Controller
{
    public function __construct(private CategoryService $categories) {}

    /**
     * List the category tree
     *
     * Every category with its children, hidden ones included (`is_hidden`, `is_hidden_by_parent`). Names carry `ar` and `en` (`en` is null when missing). Needs `categories.manage`.
     */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->categories->tree());
    }

    /**
     * Add a category
     *
     * Multipart. Without `parent_id` it is a main category; with it, a child of that category at any depth up to `catalog.max_depth`. Arabic name and `image` (JPG, PNG or WebP, up to 2 MB) are required, English name is optional. Audited. Needs `categories.manage`.
     *
     * @errors validation.failed validation.arabic_required catalog.max_depth_exceeded catalog.category_has_ads
     */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create($this->admin($request), $request->validated('name'), $request->validated('parent_id'), $request->file('image'));

        return ApiResponse::success(new CategoryResource($category), status: 201);
    }

    /**
     * Rename a category
     *
     * Replaces the Arabic and English names. Audited. Needs `categories.manage`.
     *
     * @errors validation.arabic_required
     */
    public function update(RenameCategoryRequest $request, Category $category): JsonResponse
    {
        return ApiResponse::success(new CategoryResource($this->categories->rename($this->admin($request), $category, $request->validated('name'))));
    }

    /**
     * Replace a category image
     *
     * Multipart `image` (JPG, PNG or WebP by content, up to 2 MB). The old file is deleted. Audited. Needs `categories.manage`.
     *
     * @errors validation.failed
     */
    public function image(CategoryImageRequest $request, Category $category): JsonResponse
    {
        return ApiResponse::success(new CategoryResource($this->categories->replaceImage($this->admin($request), $category, $request->file('image'))));
    }

    /**
     * Reorder categories
     *
     * `ids` must be exactly the current categories under `parent_id` (null for main categories), in the new order. Audited. Needs `categories.manage`.
     *
     * @errors validation.failed
     */
    public function reorder(ReorderCategoriesRequest $request): JsonResponse
    {
        $this->categories->reorder($this->admin($request), $request->validated('parent_id'), $request->validated('ids'));

        return ApiResponse::message('categories_reordered');
    }

    /**
     * Move a category
     *
     * Moves the category with its whole subtree under `parent_id` (null for the top). Only the category's own parent changes; ads keep their categories. Refused when the target is the category itself or inside its subtree, when the target holds ads, when a category with ads moves to the top, when the deepest category would pass `catalog.max_depth`, and when a visible field of the moved subtree has the same Arabic label as a visible field of the new ancestors (the clashing labels come back in `errors.labels`). Audited. Needs `categories.manage`.
     *
     * @errors validation.failed catalog.invalid_parent catalog.category_has_ads catalog.max_depth_exceeded catalog.label_taken
     */
    public function move(MoveCategoryRequest $request, Category $category): JsonResponse
    {
        return ApiResponse::success(new CategoryResource($this->categories->move($this->admin($request), $category, $request->validated('parent_id'))));
    }

    /**
     * Hide a category
     *
     * Hides the category and, by computation, everything under it. Ads are not touched: existing ads keep working, but no new ad can be posted there. Audited. Needs `categories.manage`.
     */
    public function hide(Request $request, Category $category): JsonResponse
    {
        return ApiResponse::success(new CategoryResource($this->categories->hide($this->admin($request), $category)));
    }

    /**
     * Show a category
     *
     * Puts a hidden category back in the public tree. Audited. Needs `categories.manage`.
     */
    public function show(Request $request, Category $category): JsonResponse
    {
        return ApiResponse::success(new CategoryResource($this->categories->show($this->admin($request), $category)));
    }

    /**
     * Remove a category
     *
     * Refused while the category has subcategories or holds ads. The image file is deleted. Audited. Needs `categories.manage`.
     *
     * @errors catalog.category_has_children catalog.category_has_ads
     */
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
