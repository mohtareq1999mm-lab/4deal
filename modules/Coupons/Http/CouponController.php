<?php

namespace Modules\Coupons\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Coupons\Http\Requests\ListCouponsRequest;
use Modules\Coupons\Http\Resources\CouponDashboardResource;
use Modules\Coupons\Http\Resources\CouponDetailResource;
use Modules\Coupons\Http\Resources\CouponResource;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Services\CouponBatchService;
use Modules\Coupons\Services\CouponDashboardService;

class CouponController extends Controller
{
    public function __construct(private CouponBatchService $batches, private CouponDashboardService $dashboard) {}

    /**
     * List coupons
     *
     * The coupon dashboard, newest first. Filters: `partner_id`, `batch_id` and `status` (`unused`, `reserved`, `used`, `expired`, `disabled`). Paged (`page`, `per_page`). The status is the first match of: used (a confirmed use), reserved (a reserved use), disabled (the coupon or its batch), expired (the end date passed; worked out, not stored), unused. A used coupon stays `used` after it is disabled. `uses_left` is the uses the batch still allows. `meta.counts` holds the coupons per status for the partner and batch filter, whatever the status filter and the page.
     *
     * **Permission:** `coupons.view` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: an unknown `status` or a `partner_id` or `batch_id` that is not a positive number.
     *
     * **Tests:** TC-E6-05-01, TC-E6-05-02, TC-E6-05-03, TC-E6-05-05.
     *
     * @errors validation.failed
     */
    public function index(ListCouponsRequest $request): JsonResponse
    {
        $result = $this->dashboard->list(ApiResponse::perPage($request), $request->partnerId(), $request->batchId(), $request->status());

        return ApiResponse::success(CouponDashboardResource::collection($result['page']->items())->resolve(), ApiResponse::pageMeta($result['page']) + ['counts' => $result['counts']]);
    }

    /**
     * One coupon
     *
     * The coupon with its batch, partner, status, `uses_left` and every use, oldest first: the User (name, email, mobile), the `payment_request_id`, the use `state` (`reserved`, `confirmed`, `released`) and the reserved, confirmed and released times.
     *
     * **Permission:** `coupons.view` (Admin bearer token).
     *
     * **Errors:** 404 `http.not_found` when there is no such coupon.
     *
     * **Tests:** TC-E6-05-04, TC-E6-05-05.
     *
     * @errors http.not_found
     */
    public function show(int $coupon): JsonResponse
    {
        return ApiResponse::success(new CouponDetailResource($this->dashboard->detail($coupon)));
    }

    /**
     * Disable a coupon
     *
     * No new uses of this coupon; reserved and used uses stay. There is no delete. Disabling a disabled coupon changes and audits nothing. Audited as `coupon.disabled`.
     *
     * **Permission:** `coupons.manage` (Admin bearer token).
     *
     * **Errors:** only the common ones (404 `http.not_found` for an unknown id).
     *
     * **Tests:** TC-E6-02-08, TC-E6-02-10.
     *
     * @errors http.not_found
     */
    public function disable(Request $request, Coupon $coupon): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');

        return ApiResponse::success(new CouponResource($this->batches->disableCoupon($admin, $coupon)));
    }
}
