<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Catalog\Http\Resources\FieldTypeResource;
use Modules\Catalog\Services\FieldTypeService;

class FieldTypeController extends Controller
{
    public function __construct(private FieldTypeService $fieldTypes) {}

    /**
     * List field types
     *
     * Every input type an Admin can pick for a category field, with its translated name, the settings it accepts, and whether it can be filterable or has options. Needs `categories.manage`.
     */
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success(FieldTypeResource::collection($this->fieldTypes->all())->resolve());
    }
}
