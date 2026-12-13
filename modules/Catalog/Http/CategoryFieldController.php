<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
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
use Modules\Catalog\Support\CatalogDocExamples;

class CategoryFieldController extends Controller
{
    public function __construct(private CategoryFieldService $fields, private CategoryFormService $forms) {}

    /**
     * List a category's fields
     *
     * Inherited fields first (main category down to the parent, each level in its own order), then the category's own, hidden ones included, each with its options (hidden options included). Inherited fields carry `inherited_from` (`id` and `name` of the category they belong to) and are changed only on that category; own fields have `inherited_from: null`. System fields (the gallery) of ancestors are left out; a system field on the category itself shows with `is_active: false` unless it is a main category.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (404 `http.not_found` for an unknown category id).
     *
     * **Tests:** TC-E2-03-11, TC-E2-04-09, TC-E2-05-01, TC-E2-05-02, TC-E2-05-03, TC-E2-05-05, TC-E2-05-07.
     */
    #[Response(200, 'Inherited fields first, then the category\'s own.', type: CatalogDocExamples::ADMIN_FIELDS_TYPE, examples: [CatalogDocExamples::ADMIN_FIELDS_OK])]
    public function index(Category $category): JsonResponse
    {
        return ApiResponse::success($this->forms->adminFields($category));
    }

    /**
     * Add a field to a category
     *
     * `field_type` is a key from the field type list and never changes afterwards. Arabic `label` is required, English is optional. `is_filterable` is allowed only for number, single-choice, multiple-choice and yes-or-no types. `settings` accepts only the names the type lists (number: `min`, `max` not below `min`, `decimals` 0 to 2; images and video: `max_files` and `max_size_mb` within the Settings ranges; video also needs `mode` of `upload`, `link` or `both`). Label rule: the Arabic label must not be used by another visible field of this category, its ancestors or any category below it (hidden and system fields do not count). The field goes last. Descendants inherit it at once. Audited as `category_field.created`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: unknown `field_type`, wrong `settings` value (`errors.settings.<name>`), or a malformed flag or placeholder.
     * - 422 `validation.arabic_required`: `label.ar` missing or without Arabic letters.
     * - 422 `catalog.field_not_filterable`: `is_filterable` true on a type that cannot be filtered.
     * - 422 `catalog.label_taken`: the Arabic label clashes with a visible field above or below; `errors.labels` lists it.
     * - 404 `http.not_found`: unknown category id.
     *
     * **Tests:** TC-E2-03-01, TC-E2-03-02, TC-E2-03-03, TC-E2-03-05, TC-E2-03-06, TC-E2-03-09, TC-E2-03-10, TC-E2-04-01.
     *
     * @errors validation.failed validation.arabic_required catalog.field_not_filterable catalog.label_taken
     */
    #[Response(201, 'The new field with its (empty) options.', examples: [CatalogDocExamples::FIELD_OK])]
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
     * Send only what changes: `label`, `placeholder`, `is_required`, `is_filterable`, `settings`. `settings` are merged over the saved ones: send only the names that change, and a null value removes a name. Sending `field_type` is refused because the type is locked. A request that changes nothing writes and audits nothing. Saved ad values are keyed by field id, so a change never touches them; a field made required applies at the next validation only. The label rule of the add endpoint applies again when the Arabic label changes. Audited as `category_field.updated`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `field_type` sent (locked), or a wrong `settings` value.
     * - 422 `validation.arabic_required`: `label` sent without an Arabic `label.ar`.
     * - 422 `catalog.field_not_filterable`: `is_filterable` true on a type that cannot be filtered.
     * - 422 `catalog.label_taken`: the new Arabic label clashes with a visible field above or below.
     * - 404 `http.not_found`: unknown field id.
     *
     * **Tests:** TC-E2-03-08, TC-E2-03-09, TC-E2-03-10, TC-E2-06-05, TC-E2-06-06.
     *
     * @errors validation.failed validation.arabic_required catalog.field_not_filterable catalog.label_taken
     */
    #[Response(200, 'The field after the change.', examples: [CatalogDocExamples::FIELD_OK])]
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
     * `ids` must be exactly the category's own field ids, hidden ones included, in the new order. Ids of an ancestor's field or of another category are refused. Inherited fields keep their parents' order. Audited as `category_field.reordered`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `ids` is not exactly the category's own field ids (`errors.ids`).
     * - 404 `http.not_found`: unknown category id.
     *
     * **Tests:** TC-E2-03-07.
     *
     * @errors validation.failed
     */
    #[Response(200, 'Reordered. `data` is null and `message` is translated from `Accept-Language`.', examples: [CatalogDocExamples::FIELDS_REORDERED])]
    public function reorder(ReorderIdsRequest $request, Category $category): JsonResponse
    {
        $this->fields->reorder($this->admin($request), $category, $request->validated('ids'));

        return ApiResponse::message('category_fields_reordered');
    }

    /**
     * Hide a field
     *
     * This is how a field is removed: the field and its saved ad values are kept, and the field leaves the form of its category and of every category below. A field is never deleted. Hiding a field that is already hidden changes and audits nothing. A system field (the main category's Images gallery) cannot be hidden. Only the category that owns the field can hide it; an inherited field is hidden on its own category. Audited as `category_field.hidden`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 409 `catalog.system_field`: the field is a system field.
     * - 404 `http.not_found`: unknown field id.
     *
     * **Tests:** TC-E2-04-05, TC-E2-05-03, TC-E2-05-04, TC-E2-06-01.
     *
     * @errors catalog.system_field
     */
    #[Response(200, 'The field with `is_hidden: true`.', examples: [CatalogDocExamples::FIELD_HIDDEN_OK])]
    public function hide(Request $request, CategoryField $field): JsonResponse
    {
        return ApiResponse::success(new CategoryFieldResource($this->fields->hide($this->admin($request), $field)));
    }

    /**
     * Show a field
     *
     * Puts a hidden field back in the forms. The label rule is checked again, because another field may have taken the label (or a move may have created a clash) while this one was hidden. Showing a visible field changes and audits nothing. Audited as `category_field.shown`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `catalog.label_taken`: the Arabic label now clashes with a visible field above or below.
     * - 404 `http.not_found`: unknown field id.
     *
     * **Tests:** TC-E2-06-01. The clash after a move is covered by `CategoryMoveTest::test_a_hidden_field_cannot_be_shown_after_a_move_made_its_label_clash`.
     *
     * @errors catalog.label_taken
     */
    #[Response(200, 'The field with `is_hidden: false`.', examples: [CatalogDocExamples::FIELD_OK])]
    public function show(Request $request, CategoryField $field): JsonResponse
    {
        return ApiResponse::success(new CategoryFieldResource($this->fields->show($this->admin($request), $field)));
    }

    /**
     * Add an option to a choice field
     *
     * Only single-choice and multiple-choice fields have options. Arabic `name` is required, English is optional. The option goes last and appears in the form at once. Audited as `category_field_option.created`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: the field type has no options (`errors.field`), or `name` is malformed.
     * - 422 `validation.arabic_required`: `name.ar` missing or without Arabic letters.
     * - 404 `http.not_found`: unknown field id.
     *
     * **Tests:** TC-E2-03-04, TC-E2-03-10.
     *
     * @errors validation.failed validation.arabic_required
     */
    #[Response(201, 'The new option.', examples: [CatalogDocExamples::OPTION_OK])]
    public function storeOption(RenameCategoryRequest $request, CategoryField $field): JsonResponse
    {
        return ApiResponse::success(new CategoryFieldOptionResource($this->fields->addOption($this->admin($request), $field, $request->validated('name'))), status: 201);
    }

    /**
     * Rename an option
     *
     * Replaces the Arabic and English names. Saved ad values hold option ids, so a rename never changes an ad. Audited as `category_field_option.updated`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.arabic_required`: `name.ar` missing or without Arabic letters.
     * - 404 `http.not_found`: unknown option id.
     *
     * **Tests:** TC-E2-03-04, TC-E2-03-10.
     *
     * @errors validation.arabic_required
     */
    #[Response(200, 'The renamed option.', examples: [CatalogDocExamples::OPTION_OK])]
    public function updateOption(RenameCategoryRequest $request, CategoryFieldOption $option): JsonResponse
    {
        return ApiResponse::success(new CategoryFieldOptionResource($this->fields->renameOption($this->admin($request), $option, $request->validated('name'))));
    }

    /**
     * Reorder a field's options
     *
     * `ids` must be exactly the field's option ids, hidden ones included, in the new order. Audited as `category_field_option.reordered`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `ids` is not exactly the field's option ids (`errors.ids`).
     * - 404 `http.not_found`: unknown field id.
     *
     * **Tests:** TC-E2-03-04, TC-E2-03-07.
     *
     * @errors validation.failed
     */
    #[Response(200, 'Reordered. `data` is null and `message` is translated from `Accept-Language`.', examples: [CatalogDocExamples::OPTIONS_REORDERED])]
    public function reorderOptions(ReorderIdsRequest $request, CategoryField $field): JsonResponse
    {
        $this->fields->reorderOptions($this->admin($request), $field, $request->validated('ids'));

        return ApiResponse::message('field_options_reordered');
    }

    /**
     * Hide an option
     *
     * The option is kept (ads that chose it still show it) and leaves the forms for new input. Hiding a hidden option changes and audits nothing. Audited as `category_field_option.hidden`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (404 `http.not_found` for an unknown option id).
     *
     * **Tests:** TC-E2-03-04, TC-E2-03-10.
     */
    #[Response(200, 'The option with `is_hidden: true`.', examples: [CatalogDocExamples::OPTION_OK])]
    public function hideOption(Request $request, CategoryFieldOption $option): JsonResponse
    {
        return ApiResponse::success(new CategoryFieldOptionResource($this->fields->hideOption($this->admin($request), $option)));
    }

    /**
     * Show an option
     *
     * Puts a hidden option back in the forms. Showing a visible option changes and audits nothing. Audited as `category_field_option.shown`.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (404 `http.not_found` for an unknown option id).
     *
     * **Tests:** TC-E2-03-04, TC-E2-03-10.
     */
    #[Response(200, 'The option with `is_hidden: false`.', examples: [CatalogDocExamples::OPTION_OK])]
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
