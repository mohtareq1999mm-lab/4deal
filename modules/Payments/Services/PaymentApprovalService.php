<?php

namespace Modules\Payments\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Identity\Repositories\UserRepository;
use Modules\Payments\Enums\PaymentRequestStatus;
use Modules\Payments\Jobs\ProcessInvoiceDocument;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Repositories\PaymentRequestRepository;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Repositories\PackageRepository;
use Modules\Subscriptions\Services\SubscriptionService;

/**
 * Approval (D5, D7, D10, D11, D16): one transaction that creates the subscription from the frozen terms, issues the
 * invoice and marks the request approved. Any failure rolls back all of it, and the invoice number with it.
 * After the commit a queued job makes the PDF and tells the user (InvoiceDocumentService); its failure never undoes the approval.
 * Lock order: the request row, then the user row (the package row is not locked, the terms are frozen).
 */
class PaymentApprovalService
{
    public function __construct(
        private PaymentRequestRepository $requests,
        private PackageRepository $packages,
        private UserRepository $users,
        private SubscriptionService $subscriptions,
        private InvoiceService $invoices,
        private AuditLogger $audit,
    ) {}

    /**
     * @throws ApiException 404, 409 `payments.request_not_pending`
     */
    public function approve(Admin $admin, int $id): PaymentRequest
    {
        return DB::transaction(function () use ($admin, $id): PaymentRequest {
            $request = $this->requests->findForUpdate($id) ?? throw new ApiException(ErrorCode::NotFound);

            if (! $request->isPending()) {
                throw new ApiException(ErrorCode::PaymentsRequestNotPending);
            }

            $user = $this->users->findForUpdate($request->user_id);
            $subscription = $this->subscriptions->grant($user, $this->packages->find($request->package_id), SubscriptionSource::Purchase, terms: $request->package_snapshot);
            $invoice = $this->invoices->issue($request, $user, $subscription);

            $this->requests->update($request, [
                'status' => PaymentRequestStatus::Approved,
                'reviewed_by' => $admin->id,
                'reviewed_at' => Carbon::now(),
            ]);
            $this->audit->log('payment.approved', $request, ['status' => PaymentRequestStatus::Pending->value], [
                'status' => PaymentRequestStatus::Approved->value,
                'invoice_number' => $invoice->number,
                'subscription_id' => $subscription->id,
            ], actor: $admin);
            // After commit: a rolled-back approval makes no PDF and tells nobody (D10).
            ProcessInvoiceDocument::dispatch($invoice->id)->afterCommit();

            return $request;
        });
    }
}
