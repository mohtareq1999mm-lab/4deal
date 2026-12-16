<?php

namespace Modules\Subscriptions\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ads\Services\StoppedAdService;
use Modules\Identity\Models\User;
use Modules\Subscriptions\Http\Requests\ChooseAdsRequest;
use Modules\Subscriptions\Http\Resources\SubscriptionResource;
use Modules\Subscriptions\Services\SubscriptionService;
use Modules\Subscriptions\Support\SubscriptionDocExamples;

class SubscriptionController extends Controller
{
    public function __construct(private SubscriptionService $subscriptions, private StoppedAdService $stopped) {}

    /**
     * My subscriptions
     *
     * The owner's dashboard: `free_allowance` (the Epic 3 counters) and one card per subscription, newest first, with `state` (`approved`, `active`, `ended`), `starts_at`, `ends_at`, `ads_used`, `ads_left`, `home_page_used`, `home_page_left` and `choice_ends_at` (the end of the owner's choice window, null when none is open; see `POST /me/subscriptions/{subscription}/choice`). Counts are calculated, never stored. An approved gift before its start carries `card_text`: "Gift from 4Deal: <package>. Starts <date>, ends <date>." in the request language, with the full ad count as `ads_left`. A purchase has no dates until it starts.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`).
     *
     * **Tests:** TC-E4-05-05, TC-E4-05-06, TC-E4-05-07.
     *
     * @errors auth.unauthenticated
     */
    #[Response(200, 'The free allowance card and the subscription cards.', type: 'array{success: true, data: array{free_allowance: array{slots: int, used: int, free: int, renews_monthly: bool, duration_days: int}, subscriptions: list<array{id: int, source: string, state: string, package_id: int, package_name: string, starts_at: string|null, ends_at: string|null, ads_count: int, ads_used: int, ads_left: int, home_page_slots: int, home_page_used: int, home_page_left: int, card_text: string|null, choice_ends_at: string|null}>}, request_id: string}', examples: [SubscriptionDocExamples::DASHBOARD_OK])]
    public function mine(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('api');
        $dashboard = $this->subscriptions->dashboard($user);

        return ApiResponse::success(['free_allowance' => $dashboard['free_allowance'], 'subscriptions' => SubscriptionResource::collection($dashboard['subscriptions'])->resolve()]);
    }

    /**
     * Choose which stopped ads come back
     *
     * Answers a choice window (D18): when the ads an ended subscription stopped do not fit a new subscription, the card shows `choice_ends_at` (2 days after the grant). Send the ids of the stopped ads that come back, at most the free places. They are published at once with no review and run until the subscription ends; every other stopped ad that passed the checks is deleted (kept for a month). Without a choice by `choice_ends_at`, the oldest ads that fit are kept and the rest deleted. Nothing is deleted while the window is open.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 409 `ads.invalid_state`: no choice window is open on this subscription.
     * - 422 `validation.failed`: `ad_ids` is missing, holds an ad that is not a stopped ad of yours, or holds more ads than free places.
     * - 404 `http.not_found`: no such subscription, or it is not yours.
     *
     * **Tests:** TC-E4-09-10.
     *
     * @errors validation.failed ads.invalid_state http.not_found
     */
    #[Response(200, 'How many ads came back and how many were deleted.', type: 'array{success: true, data: array{kept: int, removed: int}, request_id: string}', examples: [['success' => true, 'data' => ['kept' => 2, 'removed' => 1], 'request_id' => SubscriptionDocExamples::REQUEST_ID]])]
    public function choose(ChooseAdsRequest $request, int $subscription): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('api');

        return ApiResponse::success($this->stopped->choose($user, $subscription, array_map('intval', $request->validated('ad_ids'))));
    }

    /**
     * List a user's subscriptions
     *
     * Every subscription of one user, newest first, in the same card shape as `GET /me/subscriptions`.
     *
     * **Permission:** `subscriptions.view` (Admin bearer token).
     *
     * **Errors:** only the common ones (404 `http.not_found` for an unknown user).
     *
     * **Tests:** TC-E4-07-07.
     *
     * @errors auth.unauthenticated http.not_found
     */
    #[Response(200, "The user's subscription cards.", type: 'array{success: true, data: list<array{id: int, source: string, state: string, package_id: int, package_name: string, starts_at: string|null, ends_at: string|null, ads_count: int, ads_used: int, ads_left: int, home_page_slots: int, home_page_used: int, home_page_left: int, card_text: string|null, choice_ends_at: string|null}>, request_id: string}', examples: [SubscriptionDocExamples::LIST_OK])]
    public function index(int $user): JsonResponse
    {
        return ApiResponse::success(SubscriptionResource::collection($this->subscriptions->forUser($user)));
    }
}
