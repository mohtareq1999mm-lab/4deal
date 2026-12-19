<?php

namespace Modules\Coupons\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Coupons\Http\Requests\CheckCouponRequest;
use Modules\Coupons\Services\CouponService;
use Modules\Identity\Models\User;

class CouponCheckController extends Controller
{
    public function __construct(private CouponService $coupons) {}

    /**
     * Check a coupon
     *
     * Shows what a coupon does to the price of a package before you send the payment request. It reserves nothing and changes nothing. Spaces in `coupon_code` are removed and letters are upper-cased. A wrong code counts as one of your 5 wrong attempts in 15 minutes; this route and `POST /me/payment-requests` share that count, and a right code does not count. `price`, `discount` and `total` are whole EGP; the discount is a percentage rounded half up, or a fixed amount never above the price.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 422 `validation.failed`: a missing or unknown `package_id`, or a missing `coupon_code`.
     * - 422 `coupons.invalid`: unknown, disabled or not started.
     * - 422 `coupons.expired`: past its end date.
     * - 422 `coupons.wrong_package`: the coupon does not apply to this package.
     * - 422 `coupons.used_up`: no uses left, or you already hold a reserved or confirmed use of it.
     * - 409 `packages.not_on_sale`: the package is not on sale.
     * - 429 `auth.too_many_attempts`: 5 wrong codes in 15 minutes; wait for `retry_after` seconds.
     *
     * **Tests:** TC-E6-03-11, TC-E6-03-08 to 10.
     *
     * @errors validation.failed coupons.invalid coupons.expired coupons.wrong_package coupons.used_up packages.not_on_sale auth.too_many_attempts auth.unauthenticated
     */
    public function __invoke(CheckCouponRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('api');
        $quote = $this->coupons->preview($user->id, $request->integer('package_id'), (string) $request->input('coupon_code'));

        return ApiResponse::success(['price' => $quote->price, 'discount' => $quote->discount, 'total' => $quote->total]);
    }
}
