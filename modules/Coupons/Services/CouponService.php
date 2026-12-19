<?php

namespace Modules\Coupons\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Http\Throttle;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Modules\Coupons\Repositories\CouponRepository;
use Modules\Coupons\Support\CouponDiscount;
use Modules\Coupons\Support\CouponQuote;
use Modules\Subscriptions\Repositories\PackageRepository;

/**
 * The one seam Payments calls: check, reserve, confirm, release (D20). Coupons never reads or writes payment requests;
 * a use only holds the request id. A User gets 5 wrong codes in 15 minutes, check and submit share the count (D5, D14).
 */
class CouponService
{
    public const WRONG_ATTEMPTS = 5;

    public const WRONG_ATTEMPT_WINDOW_SECONDS = 900;

    public function __construct(
        private CouponRepository $coupons,
        private PackageRepository $packages,
    ) {}

    /**
     * The preview of `POST /me/coupons/check`: reserves nothing.
     *
     * @throws ValidationException 422 for an unknown package
     * @throws ApiException 409 `packages.not_on_sale`
     * @throws ApiException 422 `coupons.*`, 429 `auth.too_many_attempts`
     */
    public function preview(int $userId, int $packageId, string $code): CouponQuote
    {
        try {
            $package = $this->packages->find($packageId);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages(['package_id' => [__('validation.exists', ['attribute' => 'package_id'])]]);
        }

        if (! $package->is_on_sale) {
            throw new ApiException(ErrorCode::PackagesNotOnSale);
        }

        return $this->check($userId, $package->id, $package->price, $code);
    }

    /**
     * Checks the code in order (D6): unknown, disabled or not started, expired, wrong package, used up. A wrong code counts
     * as an attempt. With `$lock` the coupon row is locked until the transaction ends and the uses are read under that lock (D9).
     *
     * @throws ApiException 422 `coupons.invalid`, `coupons.expired`, `coupons.wrong_package`, `coupons.used_up`, 429 `auth.too_many_attempts`
     */
    public function check(int $userId, int $packageId, int $price, string $code, bool $lock = false): CouponQuote
    {
        $key = 'coupon-wrong-attempts:'.$userId;
        Throttle::assertNotLocked([$key => self::WRONG_ATTEMPTS]);

        try {
            return $this->checkCode($userId, $packageId, $price, self::normalise($code), $lock);
        } catch (ApiException $exception) {
            RateLimiter::hit($key, self::WRONG_ATTEMPT_WINDOW_SECONDS);

            throw $exception;
        }
    }

    /**
     * Writes the reserved use of a quote taken with the lock, inside the same transaction.
     */
    public function reserve(CouponQuote $quote, int $userId, int $paymentRequestId): void
    {
        $this->coupons->reserveUse($quote->couponId, $userId, $paymentRequestId);
    }

    /**
     * Approval: the reserved use of this request becomes confirmed. No check: a reserved use is honoured (D9).
     */
    public function confirm(int $paymentRequestId): void
    {
        $this->coupons->confirmUse($paymentRequestId);
    }

    /**
     * Rejection or owner cancel: the reserved use of this request is released.
     */
    public function release(int $paymentRequestId): void
    {
        $this->coupons->releaseUse($paymentRequestId);
    }

    public static function normalise(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/u', '', $code));
    }

    private function checkCode(int $userId, int $packageId, int $price, string $code, bool $lock): CouponQuote
    {
        $coupon = $lock ? $this->coupons->findByCodeForUpdate($code) : $this->coupons->findByCode($code);
        $batch = $coupon?->batch;

        if ($coupon === null || $batch === null || $coupon->is_disabled || $batch->is_disabled || $batch->starts_at->isFuture()) {
            throw new ApiException(ErrorCode::CouponsInvalid);
        }

        if ($batch->ends_at->isPast()) {
            throw new ApiException(ErrorCode::CouponsExpired);
        }

        if (! in_array($packageId, $batch->package_ids, true)) {
            throw new ApiException(ErrorCode::CouponsWrongPackage);
        }

        $held = $this->coupons->heldUseCount($coupon, $lock);

        if ($held >= $batch->uses_per_coupon || $this->coupons->userHoldsUse($coupon, $userId)) {
            throw new ApiException(ErrorCode::CouponsUsedUp);
        }

        $discount = CouponDiscount::of($batch->discount_type, $batch->discount_value, $price);

        return new CouponQuote($coupon->id, $coupon->code, $batch->discount_type, $batch->discount_value, $price, $discount, $price - $discount);
    }
}
