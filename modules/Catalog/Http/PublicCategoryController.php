<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Modules\Catalog\Services\CategoryService;
use Modules\Catalog\Support\CatalogDocExamples;

class PublicCategoryController extends Controller
{
    public function __construct(private CategoryService $categories) {}

    /**
     * List categories
     *
     * The visible category tree with children at every depth. A hidden category is left out together with everything under it. `name` is plain text in the request language (`Accept-Language`), Arabic when the English name is missing. `is_restricted` is true when free ads are refused there (own flag or a parent's), so the new-ad flow can show a lock. `can_hold_ads` is true only for a leaf subcategory (leaf rule), so the new-ad flow offers only those; `depth` is 1 for a main category. Hidden categories never show here; the form endpoint still answers for them.
     *
     * **Permission:** public, no token needed.
     *
     * **Errors:** none besides the common rate limit (429 `http.too_many_requests`).
     *
     * **Tests:** TC-E2-01-04, TC-E2-01-07, TC-E2-01-12, TC-E2-01-14.
     */
    #[Response(200, 'The visible tree. `children` repeats this shape at every depth.', type: CatalogDocExamples::PUBLIC_CATEGORY_TREE_TYPE, examples: [CatalogDocExamples::PUBLIC_CATEGORY_TREE_OK])]
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success($this->categories->visibleTree(app()->getLocale()));
    }

    /**
     * Show a public category
     *
     * `{category}` is the category number or `{number}-{anything}`; only the number is used. The answer carries the canonical `path` (`/categories/{id}-{slug}`, the slug from the Arabic name, Arabic letters kept) and `seo` (`title`, `description`); the frontend redirects when the address differs. Children are included at every depth. A hidden category (or one under a hidden category) answers 404 like a missing one.
     *
     * **Permission:** public, no token needed.
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such category, or it is hidden.
     *
     * **Tests:** TC-E2-01-04, TC-E8-08-01, TC-E8-08-02, TC-E8-08-03.
     *
     * @errors http.not_found
     */
    #[Response(200, 'The visible category. `children` repeats the tree shape at every depth.', type: CatalogDocExamples::PUBLIC_CATEGORY_TYPE, examples: [CatalogDocExamples::PUBLIC_CATEGORY_OK])]
    public function show(string $category): JsonResponse
    {
        return ApiResponse::success($this->categories->visibleCategory((int) $category, app()->getLocale()));
    }
}
