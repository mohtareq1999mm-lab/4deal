<?php

namespace Modules\Locations\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Modules\Locations\Services\LocationService;
use Modules\Locations\Support\LocationDocExamples;

class PublicLocationController extends Controller
{
    public function __construct(private LocationService $locations) {}

    /**
     * List locations
     *
     * Visible governorates with their visible areas. A hidden governorate is left out together with its areas, and a hidden area is left out of its governorate. `name` is plain text in the request language (`Accept-Language`), Arabic when the English name is missing. Use an area `id` for `PUT /me/area`.
     *
     * **Permission:** public, no token needed.
     *
     * **Errors:** none besides the common rate limit (429 `http.too_many_requests`).
     *
     * **Tests:** TC-E2-07-04, TC-E2-07-07.
     */
    #[Response(200, 'The visible governorates with their areas.', type: LocationDocExamples::PUBLIC_LOCATION_TREE_TYPE, examples: [LocationDocExamples::PUBLIC_LOCATION_TREE_OK])]
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success($this->locations->visibleTree(app()->getLocale()));
    }
}
