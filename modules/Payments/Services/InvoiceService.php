<?php

namespace Modules\Payments\Services;

use App\Support\Time\BusinessTime;
use Modules\Identity\Models\User;
use Modules\Payments\Models\Invoice;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Repositories\InvoiceRepository;
use Modules\Settings\Settings;
use Modules\Subscriptions\Models\Subscription;

/**
 * Issues the invoice row: a frozen copy of what the PDF shows (D10, D11, D18, D23). No tax lines. Call it only inside
 * the approval transaction, so a failed approval uses no number.
 */
class InvoiceService
{
    public function __construct(
        private InvoiceRepository $invoices,
        private BusinessTime $time,
        private Settings $settings,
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
            'method_name' => $request->method['name'],
            'price' => $request->price,
            'discount' => $request->discount,
            'total' => $request->total,
            'locale' => $user->locale,
            'signature_path' => $this->settings->get('invoice_signature'),
            'issued_at' => $issuedAt->utc(),
        ]);
    }
}
