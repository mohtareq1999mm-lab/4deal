<?php

namespace Modules\Ads\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Modules\Ads\Http\Requests\CreateAdRequest;
use Modules\Ads\Http\Resources\OwnerAdResource;
use Modules\Ads\Services\AdService;
use Modules\Identity\Models\User;

class AdController extends Controller
{
    public function __construct(private AdService $ads) {}

    /**
     * Create an ad
     *
     * Send the category (a visible leaf subcategory), the title (5 to 120 characters), the description (up to 5000), an optional whole price in EGP (at least 1), a visible `area_id`, the contact numbers with their show flags, the category's field `values` by field id, the files of media fields under `media`, and the gallery as `upload_id`s from `POST /ads/uploads`. The form of a category comes from `GET /categories/{id}/form`.
     *
     * Without `subscription_id` the ad is created `pending` on the free allowance (`source` `free`) and takes one free slot. With `subscription_id` (one of your own subscriptions, `approved` or `active`) it is a paid ad: `source` is `subscription`, it takes the lowest free place of the subscription (`subscription_position`) and no free slot. Either way it is not visible to visitors until an Admin approves it; a paid ad then lasts until the subscription ends. Files are verified first (yours, unused, stored, real size and format); see `docs/epic-3/api/ads.md`.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 422 `validation.failed`: a missing or invalid field, a missing required category field (`errors.values.{field_id}`), a gallery or media list over its limit (`errors.gallery`).
     * - 422 `catalog.category_not_postable`: the category is hidden, has subcategories, or is a main category.
     * - 422 `locations.must_be_area`: `area_id` is a governorate, hidden or unknown (`errors.area_id`).
     * - 422 `ads.contact_required`: no number is both present and shown.
     * - 422 `media.invalid_upload`: an upload is not yours, already used, missing, too large or the wrong format (`errors.uploads`).
     * - 409 `ads.no_free_slot`: every free slot is held by an ad (see `GET /me/allowance`).
     * - 409 `subscriptions.no_ads_left`: the subscription has no free place.
     * - 409 `subscriptions.not_started`: a gift before its start date.
     * - 409 `subscriptions.ended`: the subscription has ended.
     * - 404 `http.not_found`: `subscription_id` is not one of your subscriptions.
     * - 401 `auth.unauthenticated`: no valid user token.
     *
     * **Tests:** TC-E3-01-01 to TC-E3-01-07, TC-E3-01-15, TC-E3-01-16, TC-E3-03-02, TC-E3-03-03.
     *
     * @errors validation.failed catalog.category_not_postable locations.must_be_area ads.contact_required media.invalid_upload ads.no_free_slot subscriptions.no_ads_left subscriptions.not_started subscriptions.ended http.not_found
     */
    #[Response(201, 'The new ad as its owner sees it: `status` is `pending`, `source` is `free` or `subscription`, `published_at` and `expires_at` are null.')]
    public function store(CreateAdRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('api');

        return ApiResponse::success(new OwnerAdResource($this->ads->create($user, $request->validated())), status: 201);
    }
}
