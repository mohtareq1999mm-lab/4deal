<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Catalog\Services\CategoryService;

class PublicCategoryController extends Controller
{
    public function __construct(private CategoryService $categories) {}

    /**
     * List categories
     *
     * Public. The visible category tree; `name` is plain text in the request language (Arabic when the English name is missing).
     */
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success($this->categories->visibleTree(app()->getLocale()));
    }
}
