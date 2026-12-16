<?php

namespace Modules\Payments\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Payments\Http\Requests\ListPaymentRequestsRequest;
use Modules\Payments\Http\Requests\RejectPaymentRequestRequest;
use Modules\Payments\Http\Resources\AdminPaymentRequestResource;
use Modules\Payments\Services\PaymentApprovalService;
use Modules\Payments\Services\PaymentReviewService;
use Symfony\Component\HttpFoundation\Response;

class AdminPaymentRequestController extends Controller
{
    public function __construct(private PaymentReviewService $reviews, private PaymentApprovalService $approvals) {}

    /**
     * List payment requests
     *
     * The review queue. Filters: `status` (`pending` by default, or `approved`, `rejected`, `cancelled`), `package_id`, `method_id`, `user_id`, and `from` / `to` (the Cairo date the request was sent, `Y-m-d`, both ends included). Pending requests come oldest first, every other status newest first. Paged (`page`, `per_page`). `meta.pending_count` is the number of all pending requests, whatever the filters. Each row shows the user, the frozen package name, the amounts, the method and `proof_url` (an Admin endpoint, not a public link).
     *
     * **Permission:** `payments.view` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: an unknown `status`, a date that is not `Y-m-d`, or `to` before `from`.
     *
     * **Tests:** TC-E5-03-01, TC-E5-03-02.
     *
     * @errors validation.failed
     */
    public function index(ListPaymentRequestsRequest $request): JsonResponse
    {
        $page = $this->reviews->paginate($request->filters(), ApiResponse::perPage($request));

        return ApiResponse::success(AdminPaymentRequestResource::collection($page->items())->resolve(), ApiResponse::pageMeta($page) + ['pending_count' => $this->reviews->pendingCount()]);
    }

    /**
     * One payment request
     *
     * The request with the frozen package terms (`package_snapshot`), the copy of the payment method, the amounts, and `package_changed`: true when the package no longer has the terms the user saw when they sent the request.
     *
     * **Permission:** `payments.view` (Admin bearer token).
     *
     * **Errors:** 404 `http.not_found` when there is no such request.
     *
     * **Tests:** TC-E5-03-03, TC-E5-03-06.
     *
     * @errors http.not_found
     */
    public function show(int $paymentRequest): JsonResponse
    {
        $request = $this->reviews->find($paymentRequest);

        return ApiResponse::success(new AdminPaymentRequestResource($request, $this->reviews->packageChangedSince($request)));
    }

    /**
     * Download a proof of payment
     *
     * Streams the proof file (not JSON): the file with its own `Content-Type`. There is no public or temporary link, and viewing is not audited.
     *
     * **Permission:** `payments.view` (Admin bearer token).
     *
     * **Errors:** 404 `http.not_found` when there is no such request or the file is missing.
     *
     * **Tests:** TC-E5-03-04, TC-E5-03-05, TC-E5-03-06.
     *
     * @errors http.not_found
     */
    public function proof(int $paymentRequest): Response
    {
        return $this->reviews->proofOf($paymentRequest);
    }

    /**
     * Approve a payment request
     *
     * Only while the request is `pending`. One step does everything or nothing: the user gets a subscription with exactly the terms they saw when they sent the request (status `approved`, not started), the invoice is issued with the next number of the Cairo year, and the request becomes `approved` (final) with the reviewer and the time. Audited as `payment.approved` with the invoice number and the subscription id. If any part fails, nothing is kept and no invoice number is used. There is no request body.
     *
     * **Permission:** `payments.approve` (Admin bearer token).
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such request.
     * - 409 `payments.request_not_pending`: the request is approved, rejected or cancelled (also when the user cancelled it at the same moment).
     *
     * **Tests:** TC-E5-03-07, TC-E5-04-01 to 05, TC-E5-06-01 to 05.
     *
     * @errors http.not_found payments.request_not_pending
     */
    public function approve(Request $request, int $paymentRequest): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');

        return ApiResponse::success(new AdminPaymentRequestResource($this->approvals->approve($admin, $paymentRequest)));
    }

    /**
     * Reject a payment request
     *
     * Only while the request is `pending`. It becomes `rejected` (final) with the `reason` (required, up to 500 characters), which the user sees. The user is told in the app and by email, in their language, and may send a new request for the same package at once. The row and the proof file are kept. Audited as `payment.rejected`.
     *
     * **Permission:** `payments.reject` (Admin bearer token).
     *
     * **Errors**
     *
     * - 422 `validation.failed`: `reason` is missing, empty or over 500 characters.
     * - 404 `http.not_found`: no such request.
     * - 409 `payments.request_not_pending`: the request is approved, rejected or cancelled.
     *
     * **Tests:** TC-E5-03-07, TC-E5-05-01 to 04.
     *
     * @errors validation.failed http.not_found payments.request_not_pending
     */
    public function reject(RejectPaymentRequestRequest $request, int $paymentRequest): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user('admin');

        return ApiResponse::success(new AdminPaymentRequestResource($this->reviews->reject($admin, $paymentRequest, (string) $request->validated('reason'))));
    }
}
