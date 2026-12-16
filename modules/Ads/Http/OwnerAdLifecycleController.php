<?php

namespace Modules\Ads\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ads\Http\Concerns\ResolvesSignedInActor;
use Modules\Ads\Http\Requests\HomePageSwitchRequest;
use Modules\Ads\Http\Requests\MoveToSubscriptionRequest;
use Modules\Ads\Http\Resources\OwnerAdResource;
use Modules\Ads\Services\AdLifecycleService;
use Modules\Identity\Models\User;

class OwnerAdLifecycleController extends Controller
{
    use ResolvesSignedInActor;

    public function __construct(private AdLifecycleService $lifecycle) {}

    /**
     * Pause my ad
     *
     * Hides a live ad from visitors. It stays with the owner, its open revision is untouched and the expiry clock keeps running: a paused ad expires on its date.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 409 `ads.invalid_state`: the ad is not live.
     * - 404 `http.not_found`: no such ad, or it is not yours.
     *
     * **Tests:** TC-E3-05-01, TC-E3-05-10, TC-E2-01-31.
     *
     * @errors ads.invalid_state http.not_found
     */
    #[Response(200, 'The ad as its owner sees it, status `paused`.')]
    public function pause(Request $request, int $ad): JsonResponse
    {
        return ApiResponse::success(new OwnerAdResource($this->lifecycle->pause($this->user($request), $ad)));
    }

    /**
     * Resume my ad
     *
     * Shows a paused ad to visitors again. A category hidden in the meantime does not block it; an ad past its expiry date is not resumed.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 409 `ads.invalid_state`: the ad is not paused, or its expiry date has passed.
     * - 404 `http.not_found`: no such ad, or it is not yours.
     *
     * **Tests:** TC-E3-05-02, TC-E3-05-10, TC-E2-01-31.
     *
     * @errors ads.invalid_state http.not_found
     */
    #[Response(200, 'The ad as its owner sees it, status `live`.')]
    public function resume(Request $request, int $ad): JsonResponse
    {
        return ApiResponse::success(new OwnerAdResource($this->lifecycle->resume($this->user($request), $ad)));
    }

    /**
     * Show my ad on the home page
     *
     * The owner's switch on a paid ad (D21). `true` needs a live ad, a subscription that is running and a free place: the subscription gives `home_page_slots` places and the dashboard card shows `home_page_used` and `home_page_left`. `false` frees the place at once. An ad that stops (paused, expired, suspended, rejected) frees its place by itself and does not return when it is live again. Placement on the home page itself is Epic 7.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 409 `ads.invalid_state`: the ad is not live, or it is a free ad.
     * - 409 `subscriptions.ended`: the subscription has ended.
     * - 409 `subscriptions.not_started`: the subscription has not started.
     * - 409 `subscriptions.no_home_page_left`: every place of the subscription is in use.
     * - 404 `http.not_found`: no such ad, or it is not yours.
     * - 422 `validation.failed`: `show_on_home_page` is missing or not a boolean.
     *
     * **Tests:** TC-E4-02-01, TC-E4-02-02, TC-E4-02-03.
     *
     * @errors validation.failed ads.invalid_state subscriptions.ended subscriptions.not_started subscriptions.no_home_page_left http.not_found
     */
    #[Response(200, 'The ad as its owner sees it, with `show_on_home_page` set.')]
    public function homePage(HomePageSwitchRequest $request, int $ad): JsonResponse
    {
        return ApiResponse::success(new OwnerAdResource($this->lifecycle->setHomePage($this->user($request), $ad, $request->boolean('show_on_home_page'))));
    }

    /**
     * Renew my expired ad
     *
     * Puts an expired ad live again from `renewable_at` (one month after its last publication) while `free_allowance_renews_monthly` is on. An unchanged ad that is still valid for its category form goes live without review and uses no new slot; `published_at` and `expires_at` restart. Checks run in this order: status, renewal on, month reached, no open revision, category accepts new ads, content valid.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 409 `ads.invalid_state`: the ad is not expired.
     * - 409 `ads.renewal_disabled`: free renewal is off; a package is needed.
     * - 409 `ads.renew_not_yet`: the month has not passed; `errors.renewable_at` is the date.
     * - 409 `ads.revision_pending`: the ad has an open revision.
     * - 422 `catalog.category_not_postable`: the category is hidden or no longer a leaf subcategory.
     * - 422 `ads.needs_edit`: the content no longer fits the form; `errors.fields` marks what to fix.
     * - 404 `http.not_found`: no such ad, or it is not yours.
     *
     * **Tests:** TC-E3-03-06, TC-E3-03-07, TC-E3-03-09 to TC-E3-03-12, TC-E3-03-14, TC-E2-01-31.
     *
     * @errors ads.invalid_state ads.renewal_disabled ads.renew_not_yet ads.revision_pending catalog.category_not_postable ads.needs_edit http.not_found
     */
    #[Response(200, 'The ad as its owner sees it, status `live`.')]
    public function renew(Request $request, int $ad): JsonResponse
    {
        return ApiResponse::success(new OwnerAdResource($this->lifecycle->renew($this->user($request), $ad)));
    }

    /**
     * Move my free ad into a package
     *
     * Moves a free ad into one of your started subscriptions without rewriting it. A live, paused or expired ad keeps its approved content and needs no review: it leaves its free slot at once (a new free ad can take it) and takes the lowest free place; its `expires_at` becomes the subscription's end. A live or expired ad is published now, which starts an `approved` purchase; a paused ad stays paused. A pending ad stays pending, and if it is rejected later its place returns to the subscription. An open revision stays open. There is no way back to free. The same call moves an ad that the end of its subscription stopped (`stopped_at` is set, status `expired` or `pending`) into another subscription of yours that is started and has room: it is published now with no review and runs until the new end (a pending ad stays pending), and its old place is released.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 409 `ads.invalid_state`: the ad is suspended, rejected, or already in a package.
     * - 422 `catalog.category_not_postable`: the category is hidden, not a leaf, or restricted and not unlocked by the package.
     * - 422 `ads.needs_edit`: the content or media does not fit the package limits; `errors.fields` marks what to fix.
     * - 409 `subscriptions.no_ads_left`: the subscription has no free place.
     * - 409 `subscriptions.not_started`: a gift before its start date.
     * - 409 `subscriptions.ended`: the subscription has ended.
     * - 404 `http.not_found`: no such ad or subscription, or it is not yours.
     *
     * **Tests:** TC-E4-06-01 to TC-E4-06-11.
     *
     * @errors validation.failed ads.invalid_state catalog.category_not_postable ads.needs_edit subscriptions.no_ads_left subscriptions.not_started subscriptions.ended http.not_found
     */
    #[Response(200, 'The ad as its owner sees it, with its `subscription_id` and place.')]
    public function moveToSubscription(MoveToSubscriptionRequest $request, int $ad): JsonResponse
    {
        return ApiResponse::success(new OwnerAdResource($this->lifecycle->moveToSubscription($this->user($request), $ad, (int) $request->validated('subscription_id'))));
    }

    /**
     * Delete my ad
     *
     * Soft deletes an ad that was never approved (pending or rejected). It disappears for everyone and its slot is free at once. It is removed for good, with its files, one month later. An ad that was ever approved cannot be deleted; it can be edited or paused (`can_delete` is false on it).
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 409 `ads.delete_not_allowed`: the ad was approved at least once.
     * - 404 `http.not_found`: no such ad, it is not yours, or it is already deleted.
     *
     * **Tests:** TC-E3-05-04 to TC-E3-05-07, TC-E3-05-10.
     *
     * @errors ads.delete_not_allowed http.not_found
     */
    #[Response(200, 'Deleted. `data` is null and `message` says so.')]
    public function destroy(Request $request, int $ad): JsonResponse
    {
        $this->lifecycle->delete($this->user($request), $ad);

        return ApiResponse::message('ad_deleted');
    }
}
