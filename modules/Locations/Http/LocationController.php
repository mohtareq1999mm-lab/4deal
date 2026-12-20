<?php

namespace Modules\Locations\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Locations\Http\Requests\HideLocationRequest;
use Modules\Locations\Http\Requests\RenameLocationRequest;
use Modules\Locations\Http\Requests\ReorderLocationsRequest;
use Modules\Locations\Http\Requests\StoreLocationRequest;
use Modules\Locations\Http\Resources\LocationResource;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationService;
use Modules\Locations\Support\LocationDocExamples;

class LocationController extends Controller
{
    public function __construct(private LocationService $locations) {}

    /**
     * List the location tree
     *
     * Every governorate with its areas, hidden ones included (`is_hidden`; an area of a hidden governorate shows its own flag). Locations have two levels: a governorate (no parent) and an area (parent is a governorate). Names carry `ar` and `en` (`en` is null when missing). The tree is read from a cache that every write clears.
     *
     * **Permission:** `locations.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`, 403 `auth.forbidden`).
     *
     * **Tests:** TC-E2-07-01, TC-E2-07-04, TC-E2-07-08.
     */
    #[Response(200, 'Governorates with their areas, hidden ones included.', type: LocationDocExamples::LOCATION_TREE_TYPE, examples: [LocationDocExamples::LOCATION_TREE_OK])]
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->locations->tree());
    }

    /**
     * Add a location
     *
     * Without `parent_id` it is a governorate; with it, an area of that governorate (an area cannot have areas). Arabic name is required, English is optional. The new location goes last among its siblings. Audited as `location.created`.
     *
     * **Permission:** `locations.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `parent_id` unknown, or a name over 100 characters.
     * - 422 `validation.arabic_required`: `name.ar` missing or without Arabic letters.
     * - 422 `locations.invalid_parent`: `parent_id` is an area, not a governorate.
     *
     * **Tests:** TC-E2-07-01, TC-E2-07-02, TC-E2-07-08.
     *
     * @errors validation.failed validation.arabic_required locations.invalid_parent
     */
    #[Response(201, 'The new location.', examples: [LocationDocExamples::LOCATION_OK])]
    public function store(StoreLocationRequest $request): JsonResponse
    {
        $location = $this->locations->create($this->admin($request), $request->validated('name'), $request->validated('parent_id'));

        return ApiResponse::success(new LocationResource($location), status: 201);
    }

    /**
     * Rename a location
     *
     * Replaces the Arabic and English names. Parent, position and visibility do not change. Audited as `location.updated`.
     *
     * **Permission:** `locations.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.arabic_required`: `name.ar` missing or without Arabic letters.
     * - 422 `validation.failed`: `name` is not an object or a name is over 100 characters.
     * - 404 `http.not_found`: unknown location id.
     *
     * **Tests:** TC-E2-07-01, TC-E2-07-08.
     *
     * @errors validation.arabic_required
     */
    #[Response(200, 'The renamed location.', examples: [LocationDocExamples::LOCATION_OK])]
    public function update(RenameLocationRequest $request, Location $location): JsonResponse
    {
        return ApiResponse::success(new LocationResource($this->locations->rename($this->admin($request), $location, $request->validated('name'))));
    }

    /**
     * Reorder locations
     *
     * `ids` must be exactly the ids of the current locations under `parent_id` (send `null` for governorates), in the new order. A missing, extra or foreign id is refused and nothing changes. Audited as `location.reordered`.
     *
     * **Permission:** `locations.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `ids` is not exactly the current sibling list (`errors.ids`), or `parent_id` is unknown.
     *
     * **Tests:** TC-E2-07-01.
     *
     * @errors validation.failed
     */
    #[Response(200, 'Reordered. `data` is null and `message` is translated from `Accept-Language`.', examples: [LocationDocExamples::LOCATIONS_REORDERED])]
    public function reorder(ReorderLocationsRequest $request): JsonResponse
    {
        $this->locations->reorder($this->admin($request), $request->validated('parent_id'), $request->validated('ids'));

        return ApiResponse::message('locations_reordered');
    }

    /**
     * Hide a location
     *
     * Hidden locations leave the public tree; a hidden governorate hides all its areas. Accounts and ads that already use the location keep it (hide never clears a saved area), but nobody can newly choose a hidden area. Visitors no longer see the ads in a hidden location (or in the areas of a hidden governorate): they leave search and their ad page and contact reveal answer 404 (Epic 7 D14); the owner still sees them in their own list. When live, unexpired ads sit in the location, the first call answers 409 `locations.hide_has_live_ads` with `meta.live_ads_count`; show the count to the Admin, then repeat the call with `confirm: true`. With no such ads it hides at once. Hiding a hidden location changes and audits nothing. Audited as `location.hidden`.
     *
     * **Permission:** `locations.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 409 `locations.hide_has_live_ads`: live ads sit in the location and `confirm` is not true; `meta.live_ads_count` holds the count.
     * - 422 `validation.failed`: `confirm` is not a boolean.
     * - 404 `http.not_found`: unknown id.
     *
     * **Tests:** TC-E2-07-04, TC-E2-07-06, TC-E2-07-08, TC-E7-01-05.
     *
     * @errors locations.hide_has_live_ads validation.failed http.not_found
     */
    #[Response(200, 'The location with `is_hidden: true`.', examples: [LocationDocExamples::LOCATION_HIDDEN_OK])]
    public function hide(HideLocationRequest $request, Location $location): JsonResponse
    {
        return ApiResponse::success(new LocationResource($this->locations->hide($this->admin($request), $location, $request->boolean('confirm'))));
    }

    /**
     * Show a location
     *
     * Puts a hidden location back in the public tree. Showing a visible location changes and audits nothing. Audited as `location.shown`.
     *
     * **Permission:** `locations.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (404 `http.not_found` for an unknown id).
     *
     * **Tests:** TC-E2-07-04, TC-E2-07-08.
     */
    #[Response(200, 'The location with `is_hidden: false`.', examples: [LocationDocExamples::LOCATION_OK])]
    public function show(Request $request, Location $location): JsonResponse
    {
        return ApiResponse::success(new LocationResource($this->locations->show($this->admin($request), $location)));
    }

    /**
     * Remove a location
     *
     * Refused while the location has areas or anything uses it (an account with this area today; ads join in Epic 3). Hide it instead when it is in use. Audited as `location.removed`. A user choosing the area between the check and the delete is also answered with `locations.in_use`.
     *
     * **Permission:** `locations.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 409 `locations.in_use`: the location has areas, or an account (later also an ad) uses it.
     * - 404 `http.not_found`: unknown location id.
     *
     * **Tests:** TC-E2-07-03 (also the race in `LocationsEndpointTest::test_a_user_choosing_the_area_during_removal_still_gets_in_use`).
     *
     * @errors locations.in_use
     */
    #[Response(200, 'Removed. `data` is null and `message` is translated from `Accept-Language`.', examples: [LocationDocExamples::LOCATION_REMOVED])]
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
