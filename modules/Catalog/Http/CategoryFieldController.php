<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Catalog\Http\Requests\RenameCategoryRequest;
use Modules\Catalog\Http\Requests\ReorderIdsRequest;
use Modules\Catalog\Http\Requests\StoreCategoryFieldRequest;
use Modules\Catalog\Http\Requests\UpdateCategoryFieldRequest;
use Modules\Catalog\Http\Resources\CategoryFieldOptionResource;
use Modules\Catalog\Http\Resources\CategoryFieldResource;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Catalog\Services\CategoryFieldService;
use Modules\Catalog\Services\CategoryFormService;

class CategoryFieldController extends Controller
{
    public function __construct(private CategoryFieldService $fields, private CategoryFormService $forms) {}

    /**
     * List a category's fields
     *
     * Inherited fields first (main category down to the parent, each level in order), then the category's own, hidden ones included, each with its options (hidden options included). Inherited fields carry `inherited_from` (`id` and `name` of the category they belong to) and are changed only on that category; own fields have `inherited_from: null`. `is_active` is false only for a system field on a category that is not a main category. Needs `categories.manage`.
     */
    public function index(Category $category): JsonResponse
    {
        return ApiResponse::success($this->forms->adminFields($category));
    }

    /**
     * Add a field to a category
     *
     * `field_type` is a key from the field type list and never changes afterwards. Arabic `label` is required, English is optional. `is_filterable` is allowed only for number, single-choice, multiple-choice and yes-or-no types. `settings` accepts only the names the type lists (number: `min`, `max`, `max` not below `min`, `decimals` 0 to 2). The Arabic label must not be used by another visible field in this category, its ancestors or any category below it. The field goes last. Audited. Needs `categories.manage`.
     *
     * @errors validation.failed validation.arabic_required catalog.field_not_filterable catalog.label_taken
     */
    public function store(StoreCategoryFieldRequest $request, Category $category): JsonResponse
    {
        $field = $this->fields->add(
            $this->admin($request),
            $category,
            $request->validated('field_type'),
            $request->validated('label'),
            $request->validated('placeholder') ?? [],
            (bool) $request->validated('is_required'),
            (bool) $request->validated('is_filterable'),
            $request->validated('settings') ?? [],
        );

        return ApiResponse::success(new CategoryFieldResource($field), status: 201);
    }

    /**
     * Change a field
     *
     * Send only what changes: `label`, `placeholder`, `is_required`, `is_filterable`, `settings`. `settings` are merged over the saved ones: send only the names that change, and a null value removes a name. Sending `field_type` is refused because the type is locked. A request that changes nothing writes and audits nothing. Saved ad values are keyed by field id, so a change never touches them. Audited. Needs `categories.manage`.
     *
     * @errors validation.failed validation.arabic_required catalog.field_not_filterable catalog.label_taken
     */
    public function update(UpdateCategoryFieldRequest $request, CategoryField $field): JsonResponse
    {
        $changes = $request->safe()->only(['label', 'placeholder', 'is_required', 'is_filterable', 'settings']);

        foreach (['is_required', 'is_filterable'] as $flag) {
            if (array_key_exists($flag, $changes)) {
                $changes[$flag] = (bool) $changes[$flag];
            }
        }

        return ApiResponse::success(new CategoryFieldResource($this->fields->update($this->admin($request), $field, $changes)));
    }

    /**
     * Reorder a category's fields
     *
     * `ids` must be exactly the category's own field ids, hidden ones included, in the new order. Audited. Needs `categories.manage`.
     *
     * @errors validation.failed
     */
    public function reorder(ReorderIdsRequest $request, Category $category): JsonResponse
    {
        $this->fields->reorder($this->admin($request), $category, $request->validated('ids'));

        return ApiResponse::message('category_fields_reordered');
    }

    /**
     * Hide a field
     *
     * The field and its saved values are kept; the field leaves the forms. A field is never deleted. A system field cannot be hidden. Audited. Needs `categories.manage`.
     *
     * @errors catalog.system_field
     */
    public function hide(Request $request, CategoryField $field): JsonResponse
    {
        return ApiResponse::success(new CategoryFieldResource($this->fields->hide($this->admin($request), $field)));
    }

    /**
     * Show a field
     *
     * Puts a hidden field back in the forms. The label rule is checked again. Audited. Needs `categories.manage`.
     *
     * @errors catalog.label_taken
     */
    public function show(Request $request, CategoryField $field): JsonResponse
    {
        return ApiResponse::success(new CategoryFieldResource($this->fields->show($this->admin($request), $field)));
    }

    /**
     * Add an option to a choice field
     *
     * Arabic `name` is required, English is optional. The option goes last. Refused on a field whose type has no options. Audited. Needs `categories.manage`.
     *
     * @errors validation.failed validation.arabic_required
     */
    public function storeOption(RenameCategoryRequest $request, CategoryField $field): JsonResponse
    {
        return ApiResponse::success(new CategoryFieldOptionResource($this->fields->addOption($this->admin($request), $field, $request->validated('name'))), status: 201);
    }

    /**
     * Rename an option
     *
     * Replaces the Arabic and English names. Audited. Needs `categories.manage`.
     *
     * @errors validation.arabic_required
     */
    public function updateOption(RenameCategoryRequest $request, CategoryFieldOption $option): JsonResponse
    {
        return ApiResponse::success(new CategoryFieldOptionResource($this->fields->renameOption($this->admin($request), $option, $request->validated('name'))));
    }

    /**
     * Reorder a field's options
     *
     * `ids` must be exactly the field's option ids, hidden ones included, in the new order. Audited. Needs `categories.manage`.
     *
     * @errors validation.failed
     */
    public function reorderOptions(ReorderIdsRequest $request, CategoryField $field): JsonResponse
    {
        $this->fields->reorderOptions($this->admin($request), $field, $request->validated('ids'));

        return ApiResponse::message('field_options_reordered');
    }

    /**
     * Hide an option
     *
     * The option is kept and leaves the forms. Audited. Needs `categories.manage`.
     */
    public function hideOption(Request $request, CategoryFieldOption $option): JsonResponse
    {
        return ApiResponse::success(new CategoryFieldOptionResource($this->fields->hideOption($this->admin($request), $option)));
    }

    /**
     * Show an option
     *
     * Puts a hidden option back. Audited. Needs `categories.manage`.
     */
    public function showOption(Request $request, CategoryFieldOption $option): JsonResponse
    {
        return ApiResponse::success(new CategoryFieldOptionResource($this->fields->showOption($this->admin($request), $option)));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
