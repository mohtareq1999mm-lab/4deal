<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Modules\Catalog\Http\Resources\FieldTypeResource;
use Modules\Catalog\Services\FieldTypeService;
use Modules\Catalog\Support\CatalogDocExamples;

class FieldTypeController extends Controller
{
    public function __construct(private FieldTypeService $fieldTypes) {}

    /**
     * List field types
     *
     * The field type library: the nine input types an Admin can pick for a category field (short text, long text, number, single choice, multiple choice, yes or no, date, images, video). Each has its `key` (stored on the field and locked afterwards), a `name` translated by `Accept-Language`, the `settings` names it accepts (number: `min`, `max`, `decimals`; images: `max_files`, `max_size_mb`; video: `mode`, `max_files`, `max_size_mb`), `can_be_filterable` (true for number, single choice, multiple choice and yes or no) and `has_options` (true for the two choice types). The example shows four of the nine.
     *
     * **Permission:** `categories.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`, 403 `auth.forbidden`).
     *
     * **Tests:** TC-E2-02-01, TC-E2-02-02, TC-E2-02-04, TC-E2-02-06.
     */
    #[Response(200, 'Every field type of the library.', type: CatalogDocExamples::FIELD_TYPES_TYPE, examples: [CatalogDocExamples::FIELD_TYPES_OK])]
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success(FieldTypeResource::collection($this->fieldTypes->all())->resolve());
    }
}
