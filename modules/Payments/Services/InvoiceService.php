<?php

namespace Modules\Payments\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Files\PrivateFileStore;
use App\Support\Time\BusinessTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Identity\Models\User;
use Modules\Payments\Models\Invoice;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Repositories\InvoiceRepository;
use Modules\Settings\Settings;
use Modules\Subscriptions\Models\Subscription;
use Symfony\Component\HttpFoundation\Response;

/**
 * Issues the invoice row: a frozen copy of what the PDF shows (D10, D11, D18, D23). No tax lines. Call issue only inside
 * the approval transaction, so a failed approval uses no number. The rest is what the owner reads (D24).
 */
class InvoiceService
{
    public function __construct(
        private InvoiceRepository $invoices,
        private BusinessTime $time,
        private Settings $settings,
        private PrivateFileStore $files,
    ) {}

    public function issue(PaymentRequest $request, User $user, Subscription $subscription): Invoice
    {
        $issuedAt = $this->time->now();
        $terms = $request->package_snapshot;

        return $this->invoices->create([
            'number' => sprintf('INV-%d-%06d', $issuedAt->year, $this->invoices->nextSequence($issuedAt->year)),
            'user_id' => $user->id,
            'payment_request_id' => $request->id,
            'subscription_id' => $subscription->id,
            'user_name' => $user->name,
            'user_email' => $user->email,
            'user_mobile' => $user->mobile,
            'package_name' => $terms['name'],
            'ads_count' => $terms['ads_count'],
            'period_days' => $terms['period_days'],
            'method_name' => $request->method['name'] ?? null,
            'price' => $request->price,
            'discount' => $request->discount,
            'total' => $request->total,
            'coupon_id' => $request->coupon_id,
            'coupon_code' => $request->coupon_code,
            'coupon_discount_type' => $request->coupon_discount_type,
            'coupon_discount_value' => $request->coupon_discount_value,
            'locale' => $user->locale,
            'signature_path' => $this->settings->get('invoice_signature'),
            'issued_at' => $issuedAt->utc(),
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, Invoice>
     */
    public function paginateMine(User $user, int $perPage): LengthAwarePaginator
    {
        return $this->invoices->paginateForUser($user->id, $perPage);
    }

    /**
     * @throws ApiException 404 an unknown invoice or another user's
     */
    public function findMine(User $user, int $id): Invoice
    {
        return $this->invoices->findOwned($user->id, $id) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * Streams the stored PDF to its owner. There is no public or temporary link (D13).
     *
     * @throws ApiException 404, 409 `payments.invoice_not_ready` while the PDF is not made yet
     */
    public function pdfOf(User $user, int $id): Response
    {
        $invoice = $this->findMine($user, $id);

        return $this->files->stream($invoice->pdf_path ?? throw new ApiException(ErrorCode::PaymentsInvoiceNotReady));
    }
}
