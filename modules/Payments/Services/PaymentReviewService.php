<?php

namespace Modules\Payments\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Files\PrivateFileStore;
use App\Support\Time\BusinessTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Coupons\Services\CouponService;
use Modules\Identity\Repositories\UserRepository;
use Modules\Payments\Enums\PaymentRequestStatus;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Notifications\PaymentRejectedNotification;
use Modules\Payments\Repositories\PaymentRequestRepository;
use Modules\Subscriptions\Repositories\PackageRepository;
use Modules\Subscriptions\Repositories\SubscriptionRepository;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Admin side of a payment request: the review list, one request with its frozen terms, the proof file and the
 * rejection (D12 to D16, D25). A request is acted on under a row lock, so an Admin action and a cancel never both win.
 */
class PaymentReviewService
{
    public function __construct(
        private PaymentRequestRepository $requests,
        private PackageRepository $packages,
        private SubscriptionRepository $subscriptions,
        private UserRepository $users,
        private PrivateFileStore $files,
        private AuditLogger $audit,
        private BusinessTime $time,
        private CouponService $coupons,
    ) {}

    /**
     * @param  array{status: PaymentRequestStatus, package_id?: int|null, method_id?: string|null, user_id?: int|null, from?: string|null, to?: string|null}  $filters
     * @return LengthAwarePaginator<int, PaymentRequest>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->requests->paginateForReview($filters, $perPage);
    }

    public function pendingCount(): int
    {
        return $this->requests->countPending();
    }

    /**
     * @throws ApiException 404
     */
    public function find(int $id): PaymentRequest
    {
        return $this->requests->find($id) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * True when the package no longer has the terms the request froze (price, rights or limits; D7).
     */
    public function packageChangedSince(PaymentRequest $request): bool
    {
        $current = $this->subscriptions->copiedTerms($this->packages->find($request->package_id));

        return $current != $request->package_snapshot;
    }

    /**
     * Streams the proof file (D13). The route is behind `payments.view`; viewing is not audited.
     *
     * @throws ApiException 404
     */
    public function proofOf(int $id): Response
    {
        return $this->files->stream($this->find($id)->proof_path ?? throw new ApiException(ErrorCode::NotFound));
    }

    /**
     * Rejects a pending request with a reason; the request is final and the user is told in the app and by email (D14 to D16).
     *
     * @throws ApiException 404, 409 `payments.request_not_pending`
     */
    public function reject(Admin $admin, int $id, string $reason): PaymentRequest
    {
        return DB::transaction(function () use ($admin, $id, $reason): PaymentRequest {
            $request = $this->requests->findForUpdate($id) ?? throw new ApiException(ErrorCode::NotFound);

            if (! $request->isPending()) {
                throw new ApiException(ErrorCode::PaymentsRequestNotPending);
            }

            $this->requests->update($request, [
                'status' => PaymentRequestStatus::Rejected,
                'rejection_reason' => $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => $this->time->now()->utc(),
            ]);
            $this->coupons->release($request->id);
            $this->audit->log('payment.rejected', $request, ['status' => PaymentRequestStatus::Pending->value], ['status' => PaymentRequestStatus::Rejected->value], $reason, $admin);
            $this->users->find($request->user_id)->notify(new PaymentRejectedNotification($request->package_snapshot['name'], $reason));

            return $request;
        });
    }
}
