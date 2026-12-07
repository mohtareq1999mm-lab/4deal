<?php

namespace Modules\Locations\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Locations\Services\LocationService;

class PublicLocationController extends Controller
{
    public function __construct(private LocationService $locations) {}

    /**
     * List locations
     *
     * Public. Visible governorates with their visible areas; `name` is plain text in the request language (Arabic when the English name is missing).
     */
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success($this->locations->visibleTree(app()->getLocale()));
    }
}
