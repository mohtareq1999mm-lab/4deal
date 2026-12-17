<?php

namespace Modules\Coupons\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Coupons\Http\Resources\CouponResource;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Services\CouponBatchService;

class CouponController extends Controller
{
    public function __construct(private CouponBatchService $batches) {}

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
