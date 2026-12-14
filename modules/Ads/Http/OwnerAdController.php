<?php

namespace Modules\Ads\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ads\Http\Requests\ListOwnAdsRequest;
use Modules\Ads\Http\Resources\OwnerAdResource;
use Modules\Ads\Services\AdService;
use Modules\Ads\Services\AllowanceService;
use Modules\Identity\Models\User;

class OwnerAdController extends Controller
{
    public function __construct(private AdService $ads, private AllowanceService $allowance) {}

    /**
     * List my ads
     *
     * The signed-in user's own ads, newest first, in every status except deleted. Filter with `status`. Each item is the owner ad shown by `GET /me/ads/{ad}`.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `status` is not an ad status, or `per_page` is out of range.
     * - 401 `auth.unauthenticated`: no valid user token.
     *
     * **Tests:** TC-E3-01-07.
     *
     * @errors validation.failed
     */
    #[Response(200, 'A page of the user\'s own ads (`meta` has `page`, `per_page`, `total`, `last_page`).')]
    public function index(ListOwnAdsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('api');
        $page = $this->ads->paginateOwned($user, $request->validated('status'), ApiResponse::perPage($request));

        return ApiResponse::success(OwnerAdResource::collection($page->items())->resolve(), [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    /**
     * Show my ad
     *
     * One of the signed-in user's own ads: content, contact settings, `renewable_at` (an expired ad when renewal is on), the open revision, the rejection reason, the suspension and `can_delete`. Another user's ad, and a deleted ad, answer 404.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such ad, or it is not yours.
     * - 401 `auth.unauthenticated`: no valid user token.
     *
     * **Tests:** TC-E3-01-07.
     *
     * @errors http.not_found
     */
    #[Response(200, 'The ad as its owner sees it.')]
    public function show(Request $request, int $ad): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('api');

        return ApiResponse::success(new OwnerAdResource($this->ads->findOwned($user, $ad)));
    }

    /**
     * Show my free allowance
     *
     * `slots` (the Admin's `free_ad_slots`), `used` (slots held by the user's ads), `free` (never below 0), `renews_monthly` and `duration_days`. A slot is held by every ad that is not deleted and not rejected; lowering `slots` never touches existing ads, it only blocks new ones until `used` is under the limit.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`).
     *
     * **Tests:** TC-E3-03-02, TC-E3-03-04, TC-E3-03-05.
     */
    #[Response(200, 'The allowance counters.')]
    public function allowance(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('api');

        return ApiResponse::success($this->allowance->summary($user));
    }
}
