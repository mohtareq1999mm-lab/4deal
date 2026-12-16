<?php

namespace Modules\Subscriptions\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Subscriptions\Http\Requests\PackageRequest;
use Modules\Subscriptions\Http\Resources\PackageResource;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Services\PackageService;
use Modules\Subscriptions\Support\SubscriptionDocExamples;

class PackageController extends Controller
{
    public function __construct(private PackageService $packages) {}

    /**
     * List packages
     *
     * Every package, on sale or stopped, ordered by price then id, with its rights and media limits.
     *
     * **Permission:** `packages.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`, 403 `auth.forbidden`).
     *
     * **Tests:** TC-E4-01-05, TC-E4-01-08.
     */
    #[Response(200, 'All packages, stopped ones included.', type: 'array{success: true, data: list<array{id: int, name: array{ar: string|null, en: string|null}, price: int, ads_count: int, period_days: int, is_on_sale: bool, home_page_slots: int, top_of_category: bool, related_ads: bool, unlocked_category_ids: list<int>, max_images_per_ad: int|null, max_videos_per_ad: int|null, ad_limits: list<array{ad_number: int, max_images_per_ad: int|null, max_videos_per_ad: int|null}>}>, request_id: string}', examples: [SubscriptionDocExamples::PACKAGE_LIST_OK])]
    public function index(): JsonResponse
    {
        return ApiResponse::success(PackageResource::collection($this->packages->all()));
    }

    /**
     * Create a package
     *
     * A paid package: Arabic name (English optional), price in whole EGP, number of ads, period in days, plus rights (home page places, top of category, related ads, unlocked restricted categories) and media limits (package default and per ad number). It starts on sale. Audited as `package.created`.
     *
     * **Permission:** `packages.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: price, ads count or period below 1; a limit outside 0 to 10; an unknown category id; home page places above the ads count.
     * - 422 `validation.arabic_required`: `name.ar` missing or without Arabic letters.
     *
     * **Tests:** TC-E4-01-01, TC-E4-01-02, TC-E4-01-09.
     *
     * @errors validation.failed validation.arabic_required
     */
    #[Response(201, 'The new package.', examples: [SubscriptionDocExamples::PACKAGE_OK])]
    public function store(PackageRequest $request): JsonResponse
    {
        return ApiResponse::success(new PackageResource($this->packages->create($this->admin($request), $request->validated())), status: 201);
    }

    /**
     * Edit a package
     *
     * Replaces every field of the package (a right or limit left out turns off or clears). Running subscriptions never change: values are copied into the subscription at grant. Whether the package is on sale does not change here. Audited as `package.updated`.
     *
     * **Permission:** `packages.manage` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: same rules as creating a package.
     * - 422 `validation.arabic_required`: `name.ar` missing or without Arabic letters.
     * - 404 `http.not_found`: unknown package id.
     *
     * **Tests:** TC-E4-01-02, TC-E4-01-04, TC-E4-01-09.
     *
     * @errors validation.failed validation.arabic_required
     */
    #[Response(200, 'The edited package.', examples: [SubscriptionDocExamples::PACKAGE_OK])]
    public function update(PackageRequest $request, Package $package): JsonResponse
    {
        return ApiResponse::success(new PackageResource($this->packages->update($this->admin($request), $package, $request->validated())));
    }

    /**
     * Stop selling a package
     *
     * Hides the package from the public list. Current subscriptions are not affected. Stopping a stopped package changes and audits nothing. Audited as `package.stopped`.
     *
     * **Permission:** `packages.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (404 `http.not_found` for an unknown id).
     *
     * **Tests:** TC-E4-01-05, TC-E4-01-06, TC-E4-01-09.
     */
    #[Response(200, 'The package with `is_on_sale: false`.', examples: [SubscriptionDocExamples::PACKAGE_STOPPED_OK])]
    public function stopSelling(Request $request, Package $package): JsonResponse
    {
        return ApiResponse::success(new PackageResource($this->packages->stopSelling($this->admin($request), $package)));
    }

    /**
     * Put a package on sale again
     *
     * Shows a stopped package in the public list again. Putting a package on sale that already is changes and audits nothing. Audited as `package.put_on_sale`.
     *
     * **Permission:** `packages.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (404 `http.not_found` for an unknown id).
     *
     * **Tests:** TC-E4-01-05.
     */
    #[Response(200, 'The package with `is_on_sale: true`.', examples: [SubscriptionDocExamples::PACKAGE_OK])]
    public function putOnSale(Request $request, Package $package): JsonResponse
    {
        return ApiResponse::success(new PackageResource($this->packages->putOnSale($this->admin($request), $package)));
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user('admin');
    }
}
