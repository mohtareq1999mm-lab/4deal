<?php

namespace Modules\Subscriptions\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Modules\Admin\Models\Admin;
use Modules\Subscriptions\Http\Requests\GiftRequest;
use Modules\Subscriptions\Http\Resources\GiftPreviewResource;
use Modules\Subscriptions\Http\Resources\SubscriptionResource;
use Modules\Subscriptions\Services\SubscriptionService;
use Modules\Subscriptions\Support\SubscriptionDocExamples;

class SubscriptionGiftController extends Controller
{
    public function __construct(private SubscriptionService $subscriptions) {}

    /**
     * Preview a gift
     *
     * Step one: shows the user, the package and the dates the Admin typed. Writes nothing; send the same body to `POST /admin/users/{user}/subscription-gifts` to confirm.
     *
     * **Permission:** `subscriptions.gift` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: unknown package; a date that is not `Y-m-d`; a start before today; an end before the start.
     * - 404 `http.not_found`: unknown user.
     *
     * **Tests:** TC-E4-07-03.
     *
     * @errors validation.failed
     */
    #[Response(200, 'The user, the package and the dates to confirm.', examples: [SubscriptionDocExamples::GIFT_PREVIEW_OK])]
    public function preview(GiftRequest $request, int $user): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(new GiftPreviewResource($this->subscriptions->previewGift($user, $data['package_id'], $data['start_date'], $data['end_date'])));
    }

    /**
     * Confirm a gift
     *
     * Step two: gives the package from the start day to the end day (whole Cairo days). The subscription has source `admin_gift`, no payment request and no invoice; every package value and right is copied into it. It is `approved` before its start and `active` from it. The user is told in the app and by email; the gift is audited as `subscription.gifted`. There is no Admin cancel.
     *
     * **Permission:** `subscriptions.gift` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: same rules as the preview.
     * - 404 `http.not_found`: unknown user.
     *
     * **Tests:** TC-E4-07-01, TC-E4-07-02, TC-E4-07-04, TC-E4-07-05, TC-E4-07-06.
     *
     * @errors validation.failed
     */
    #[Response(201, 'The new subscription card.', examples: [SubscriptionDocExamples::GIFT_OK])]
    public function store(GiftRequest $request, int $user): JsonResponse
    {
        $data = $request->validated();
        /** @var Admin $admin */
        $admin = $request->user('admin');

        return ApiResponse::success(new SubscriptionResource($this->subscriptions->gift($admin, $user, $data['package_id'], $data['start_date'], $data['end_date'])), status: 201);
    }
}
