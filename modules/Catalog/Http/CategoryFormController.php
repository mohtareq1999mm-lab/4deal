<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryFormService;

class CategoryFormController extends Controller
{
    public function __construct(private CategoryFormService $forms) {}

    /**
     * Get a category's form schema
     *
     * Public. The visible fields of the category's ancestors from the top down, then its own, each level in order (a field hidden on any level is left out). Choice fields list their visible options. `label`, `placeholder` and option `name` come in the request language, Arabic when missing. `inherited` says whether the field belongs to an ancestor. Answers for hidden categories too, so ads already there can be edited: `category.can_hold_ads` is false for them, for main categories and for categories with subcategories, and the new-ad flow must not offer those.
     *
     * @errors http.not_found
     */
    public function __invoke(Category $category): JsonResponse
    {
        return ApiResponse::success($this->forms->form($category, app()->getLocale()));
    }
}
