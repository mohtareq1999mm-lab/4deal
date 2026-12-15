<?php

namespace Modules\Subscriptions\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Models\User;
use Modules\Subscriptions\Http\Resources\SubscriptionResource;
use Modules\Subscriptions\Services\SubscriptionService;
use Modules\Subscriptions\Support\SubscriptionDocExamples;

class SubscriptionController extends Controller
{
    public function __construct(private SubscriptionService $subscriptions) {}

    /**
     * My subscriptions
     *
     * The owner's dashboard: `free_allowance` (the Epic 3 counters) and one card per subscription, newest first, with `state` (`approved`, `active`, `ended`), `starts_at`, `ends_at`, `ads_used`, `ads_left`, `home_page_used` and `home_page_left`. Counts are calculated, never stored. An approved gift before its start carries `card_text`: "Gift from 4Deal: <package>. Starts <date>, ends <date>." in the request language, with the full ad count as `ads_left`. A purchase has no dates until it starts.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`).
     *
     * **Tests:** TC-E4-05-05, TC-E4-05-06, TC-E4-05-07.
     */
    #[Response(200, 'The free allowance card and the subscription cards.', type: 'array{success: true, data: array{free_allowance: array{slots: int, used: int, free: int, renews_monthly: bool, duration_days: int}, subscriptions: list<array{id: int, source: string, state: string, package_id: int, package_name: string, starts_at: string|null, ends_at: string|null, ads_count: int, ads_used: int, ads_left: int, home_page_slots: int, home_page_used: int, home_page_left: int, card_text: string|null}>}, request_id: string}', examples: [SubscriptionDocExamples::DASHBOARD_OK])]
    public function mine(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('api');
        $dashboard = $this->subscriptions->dashboard($user);

        return ApiResponse::success(['free_allowance' => $dashboard['free_allowance'], 'subscriptions' => SubscriptionResource::collection($dashboard['subscriptions'])->resolve()]);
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
     */
    #[Response(200, "The user's subscription cards.", type: 'array{success: true, data: list<array{id: int, source: string, state: string, package_id: int, package_name: string, starts_at: string|null, ends_at: string|null, ads_count: int, ads_used: int, ads_left: int, home_page_slots: int, home_page_used: int, home_page_left: int, card_text: string|null}>, request_id: string}', examples: [SubscriptionDocExamples::LIST_OK])]
    public function index(int $user): JsonResponse
    {
        return ApiResponse::success(SubscriptionResource::collection($this->subscriptions->forUser($user)));
    }
}
