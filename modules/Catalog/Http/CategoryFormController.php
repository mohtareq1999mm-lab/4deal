<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryFormService;
use Modules\Catalog\Support\CatalogDocExamples;

class CategoryFormController extends Controller
{
    public function __construct(private CategoryFormService $forms) {}

    /**
     * Get a category's form schema
     *
     * The visible fields of the category's ancestors from the top down, then its own, each level in order (inherited fields: a subcategory shows every field of its main category and of the levels between). A field hidden on any level is left out, and so are system fields and hidden options. Choice fields list their visible options; images and video fields carry `limits`; `settings` shows only when the field has some. `label`, `placeholder` and option `name` come in the request language (`Accept-Language`), Arabic when missing. `inherited` says whether the field belongs to an ancestor. `gallery` is the main category's system Images field with its limits resolved against the Settings (null when it has none). Answers for hidden categories too, so ads already there can be edited: `category.can_hold_ads` is false for them, for main categories and for categories with subcategories (leaf rule), and the new-ad flow must not offer those. Only an unknown id is a 404.
     *
     * **Permission:** public, no token needed.
     *
     * **Errors**
     *
     * - 404 `http.not_found`: unknown category id.
     *
     * **Tests:** TC-E2-03-11, TC-E2-04-06, TC-E2-05-01, TC-E2-05-04, TC-E2-05-06, TC-E2-05-07, TC-E2-05-08.
     *
     * @errors http.not_found
     */
    #[Response(200, 'The merged form of the category.', type: CatalogDocExamples::FORM_TYPE, examples: [CatalogDocExamples::FORM_OK])]
    public function __invoke(Category $category): JsonResponse
    {
        return ApiResponse::success($this->forms->form($category, app()->getLocale()));
    }
}
