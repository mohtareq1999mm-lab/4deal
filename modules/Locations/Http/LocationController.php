<?php

namespace Modules\Locations\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Locations\Http\Requests\RenameLocationRequest;
use Modules\Locations\Http\Requests\ReorderLocationsRequest;
use Modules\Locations\Http\Requests\StoreLocationRequest;
use Modules\Locations\Http\Resources\LocationResource;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationService;

class LocationController extends Controller
{
    public function __construct(private LocationService $locations) {}

    /**
     * List the location tree
     *
     * Every governorate with its areas, hidden ones included (`is_hidden`). Names carry `ar` and `en` (`en` is null when missing). Needs `locations.manage`.
     */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->locations->tree());
    }

    /**
     * Add a location
     *
     * Without `parent_id` it is a governorate; with it, an area of that governorate. Arabic name is required, English is optional. Audited. Needs `locations.manage`.
     *
     * @errors validation.arabic_required locations.invalid_parent
     */
    public function store(StoreLocationRequest $request): JsonResponse
    {
        $location = $this->locations->create($this->admin($request), $request->validated('name'), $request->validated('parent_id'));

        return ApiResponse::success(new LocationResource($location), status: 201);
    }

    /**
     * Rename a location
     *
     * Replaces the Arabic and English names. Audited. Needs `locations.manage`.
     *
     * @errors validation.arabic_required
     */
    public function update(RenameLocationRequest $request, Location $location): JsonResponse
    {
        return ApiResponse::success(new LocationResource($this->locations->rename($this->admin($request), $location, $request->validated('name'))));
    }

    /**
     * Reorder locations
     *
     * `ids` must be exactly the current locations under `parent_id` (null for governorates), in the new order. Audited. Needs `locations.manage`.
     *
     * @errors validation.failed
     */
    public function reorder(ReorderLocationsRequest $request): JsonResponse
    {
        $this->locations->reorder($this->admin($request), $request->validated('parent_id'), $request->validated('ids'));

        return ApiResponse::message('locations_reordered');
    }

    /**
     * Hide a location
     *
     * Hidden locations leave the public tree; a hidden governorate hides its areas. Accounts and ads that use it keep it. Audited. Needs `locations.manage`.
     */
    public function hide(Request $request, Location $location): JsonResponse
    {
        return ApiResponse::success(new LocationResource($this->locations->hide($this->admin($request), $location)));
    }

    /**
     * Show a location
     *
     * Puts a hidden location back in the public tree. Audited. Needs `locations.manage`.
     */
    public function show(Request $request, Location $location): JsonResponse
    {
        return ApiResponse::success(new LocationResource($this->locations->show($this->admin($request), $location)));
    }

    /**
     * Remove a location
     *
     * Refused while the location has areas or anything uses it. Audited. Needs `locations.manage`.
     *
     * @errors locations.in_use
     */
    public function destroy(Request $request, Location $location): JsonResponse
    {
        $this->locations->remove($this->admin($request), $location);

        return ApiResponse::message('location_removed');
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
