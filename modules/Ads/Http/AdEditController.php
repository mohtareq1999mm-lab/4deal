<?php

namespace Modules\Ads\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Modules\Ads\Http\Requests\EditAdRequest;
use Modules\Ads\Http\Requests\ReplaceAdRequest;
use Modules\Ads\Http\Resources\OwnerAdResource;
use Modules\Ads\Services\AdEditService;
use Modules\Identity\Models\User;

class AdEditController extends Controller
{
    public function __construct(private AdEditService $edits) {}

    /**
     * Edit or resubmit an ad
     *
     * Send the same fields as create, without `category_id` (an edit never changes the category). `gallery` and `media` list the `upload_id` of every file the ad keeps (see `upload_id` of the ad's files) and of the new uploads; files left out are dropped when the change is approved. A pending ad is changed in place and keeps its place in the queue. A rejected ad that was never approved goes back to `pending` and takes a slot again. A live, paused or expired ad keeps its approved version: the change waits as one open `edit` revision (`open_revision`) and a new edit supersedes it; it uses no slot and does not restart the duration. A rejected paid ad goes back to its own subscription and takes a place there (never a free slot). If that subscription has ended or is full, send `"as_free": true` to resubmit it as a free ad: it becomes `source = free`, leaves its subscription, takes a free slot, uses the free media limits and runs the free duration; the owner ad response `free_resubmit` tells beforehand whether that is allowed.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission. Only the owner's ad.
     *
     * **Errors**
     *
     * - 404 `http.not_found`: not your ad.
     * - 409 `ads.invalid_state`: the ad is suspended (or otherwise not editable).
     * - 409 `ads.no_free_slot`: resubmitting a rejected ad (or a rejected paid ad with `as_free`) with every free slot held.
     * - 409 `subscriptions.ended`, `subscriptions.no_ads_left`: a rejected paid ad whose own subscription has ended or is full.
     * - 409 `ads.free_resubmit_not_allowed`: `as_free` on an ad that is not a rejected paid ad, or while its subscription still has room.
     * - 422 `catalog.category_not_postable`: `as_free` in a restricted category.
     * - 422 `validation.failed`, `locations.must_be_area`, `ads.contact_required`, `media.invalid_upload`: as for create, against the ad's current category (new required fields are asked now).
     * - 401 `auth.unauthenticated`: no valid user token.
     *
     * **Tests:** TC-E3-04-01 to TC-E3-04-13, TC-E3-06-01 to TC-E3-06-05, TC-E4-09-12 to TC-E4-09-14.
     *
     * @errors http.not_found ads.invalid_state ads.no_free_slot ads.free_resubmit_not_allowed subscriptions.ended subscriptions.no_ads_left catalog.category_not_postable validation.failed locations.must_be_area ads.contact_required media.invalid_upload
     */
    #[Response(200, 'The ad as its owner sees it, with `open_revision` when a change waits for approval.')]
    public function update(EditAdRequest $request, int $ad): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('api');

        return ApiResponse::success(new OwnerAdResource($this->edits->edit($user, $ad, $request->validated())));
    }

    /**
     * Replace an ad
     *
     * Send the same fields as create, with the `category_id` of the new ad. The replacement waits as one open `replace` revision; when an Admin approves it, a new ad is created in the same slot with a new id, inheriting `published_at` and `expires_at`, and the old ad is deleted (reviews, views and contact counts do not carry over). Only a live, paused or expired ad can be replaced.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission. Only the owner's ad.
     *
     * **Errors**
     *
     * - 404 `http.not_found`: not your ad.
     * - 409 `ads.invalid_state`: the ad is not live, paused or expired.
     * - 422 `catalog.category_not_postable`: the category is hidden, has subcategories, or is a main category.
     * - 422 `validation.failed`, `locations.must_be_area`, `ads.contact_required`, `media.invalid_upload`: as for create.
     * - 401 `auth.unauthenticated`: no valid user token.
     *
     * **Tests:** TC-E3-04-07 to TC-E3-04-09.
     *
     * @errors http.not_found ads.invalid_state catalog.category_not_postable validation.failed locations.must_be_area ads.contact_required media.invalid_upload
     */
    #[Response(200, 'The old ad with `open_revision` of type `replace`; the new ad exists after approval.')]
    public function replace(ReplaceAdRequest $request, int $ad): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('api');

        return ApiResponse::success(new OwnerAdResource($this->edits->replace($user, $ad, $request->validated())));
    }
}
