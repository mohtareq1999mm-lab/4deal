<?php

namespace Modules\Payments\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Models\User;
use Modules\Payments\Http\Requests\SubmitPaymentRequestRequest;
use Modules\Payments\Http\Resources\PaymentRequestResource;
use Modules\Payments\Services\PaymentRequestService;
use Symfony\Component\HttpFoundation\Response;

class PaymentRequestController extends Controller
{
    public function __construct(private PaymentRequestService $requests) {}

    /**
     * Send a payment request
     *
     * Multipart. Pick a package that is on sale and an enabled payment method from `GET /payment-methods`, pay outside the platform, and send one proof file (JPG, PNG, WEBP or PDF, up to 5 MB, checked by its content). The request freezes the package name, price and terms and a copy of the method, so a later package or method change does not touch it. It stays `pending` until an Admin acts or you cancel it; it never changes by itself. Only one pending request per package; requests for different packages are allowed, and so is buying a package you already hold. At most 10 requests an hour. An optional `coupon_code` (spaces and letter case ignored) takes the coupon discount off the price: the request stores `price`, `discount` and `total` and freezes the coupon code and its discount terms, and reserves one use of the coupon until an Admin approves (confirmed) or rejects, or you cancel (released). One coupon per request. A wrong code counts as one of 5 wrong attempts per user in 15 minutes, shared with `POST /me/coupons/check`.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 422 `validation.failed`: a missing or unknown `package_id`, an unknown or disabled `method_id`, a method or proof missing when the total is above 0, a method or proof sent when the total is 0 after the coupon (full discount, no payment details needed), or a proof that is too big or not a JPG, PNG, WEBP or PDF.
     * - 422 `coupons.invalid`, `coupons.expired`, `coupons.wrong_package`, `coupons.used_up`: the coupon is unknown, disabled or not started; past its end date; not for this package; or has no uses left or you already hold a use of it.
     * - 409 `packages.not_on_sale`: the package is not on sale.
     * - 409 `payments.request_pending`: you already have a pending request for this package.
     * - 429 `auth.too_many_attempts`: 5 wrong coupon codes in 15 minutes.
     * - 429 `http.too_many_requests`: more than 10 requests in an hour.
     *
     * **Tests:** TC-E5-02-01 to 09, TC-E5-01-08, TC-E6-03-01 to 13, TC-E6-04-01 to 08, TC-E6-06-01 to 05, TC-E6-06-08, TC-E6-06-09.
     *
     * @errors validation.failed coupons.invalid coupons.expired coupons.wrong_package coupons.used_up packages.not_on_sale payments.request_pending http.too_many_requests auth.too_many_attempts auth.unauthenticated
     */
    public function store(SubmitPaymentRequestRequest $request): JsonResponse
    {
        $paymentRequest = $this->requests->submit($this->user($request), $request->integer('package_id'), $request->input('method_id'), $request->file('proof'), $request->input('coupon_code'));

        return ApiResponse::success(new PaymentRequestResource($paymentRequest), status: 201);
    }

    /**
     * My payment requests
     *
     * The signed-in user's requests, newest first, paged (`page`, `per_page`). Each shows its `status` (`pending`, `approved`, `rejected`, `cancelled`), the frozen package name and amounts, and the payment method in the request language.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`).
     *
     * **Tests:** TC-E5-02-11.
     *
     * @errors auth.unauthenticated
     */
    public function index(Request $request): JsonResponse
    {
        $page = $this->requests->paginateMine($this->user($request), ApiResponse::perPage($request));

        return ApiResponse::success(PaymentRequestResource::collection($page->items())->resolve(), ApiResponse::pageMeta($page));
    }

    /**
     * One of my payment requests
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors:** 404 `http.not_found` when there is no such request or it is not yours.
     *
     * **Tests:** TC-E5-02-11, TC-E5-02-12.
     *
     * @errors http.not_found auth.unauthenticated
     */
    public function show(Request $request, int $paymentRequest): JsonResponse
    {
        return ApiResponse::success(new PaymentRequestResource($this->requests->findMine($this->user($request), $paymentRequest)));
    }

    /**
     * Download my proof of payment
     *
     * Streams the proof file you sent (not JSON): the file with its own `Content-Type`. There is no public or temporary link.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors:** 404 `http.not_found` when there is no such request, it is not yours, or there is no file (a zero-total request has no proof).
     *
     * **Tests:** TC-E5-02-11, TC-E5-02-12.
     *
     * @errors http.not_found auth.unauthenticated
     */
    public function proof(Request $request, int $paymentRequest): Response
    {
        return $this->requests->proofOf($this->user($request), $paymentRequest);
    }

    /**
     * Cancel my payment request
     *
     * Only while the request is `pending`. It becomes `cancelled` (final) and you may send a new request for the same package at once. The row and the proof file are kept. Audited as `payment.cancelled`.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such request, or it is not yours.
     * - 409 `payments.request_not_pending`: the request is approved, rejected or already cancelled.
     *
     * **Tests:** TC-E5-05-05 to 08.
     *
     * @errors http.not_found payments.request_not_pending auth.unauthenticated
     */
    public function cancel(Request $request, int $paymentRequest): JsonResponse
    {
        return ApiResponse::success(new PaymentRequestResource($this->requests->cancel($this->user($request), $paymentRequest)));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user('api');
    }
}
