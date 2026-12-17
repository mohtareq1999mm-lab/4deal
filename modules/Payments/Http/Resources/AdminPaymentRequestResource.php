<?php

namespace Modules\Payments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Support\PaymentMethod;

/**
 * One payment request as the reviewing Admin sees it. The proof is an Admin endpoint behind `payments.view`, never a
 * file URL (D13). The detail adds the frozen package terms and whether the package changed since (D25).
 *
 * @property PaymentRequest $resource
 */
class AdminPaymentRequestResource extends JsonResource
{
    /**
     * @param  bool|null  $packageChanged  Set for the detail view only.
     */
    public function __construct(PaymentRequest $resource, private ?bool $packageChanged = null)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $paymentRequest = $this->resource;
        $name = $paymentRequest->package_snapshot['name'] ?? [];
        $data = [
            'id' => $paymentRequest->id,
            'status' => $paymentRequest->status->value,
            'user' => ['id' => $paymentRequest->user_id, 'name' => $paymentRequest->user?->name, 'email' => $paymentRequest->user?->email],
            'package_id' => $paymentRequest->package_id,
            'package_name' => ($name[app()->getLocale()] ?? null) ?: ($name['ar'] ?? ''),
            'method' => $paymentRequest->method === null ? null : PaymentMethod::fromArray($paymentRequest->method)->forLanguage(app()->getLocale()),
            'price' => $paymentRequest->price,
            'discount' => $paymentRequest->discount,
            'total' => $paymentRequest->total,
            'coupon_code' => $paymentRequest->coupon_code,
            'proof_url' => $paymentRequest->proof_path === null ? null : url("/api/v1/admin/payment-requests/{$paymentRequest->id}/proof"),
            'rejection_reason' => $paymentRequest->rejection_reason,
            'reviewed_at' => $paymentRequest->reviewed_at?->toIso8601String(),
            'created_at' => $paymentRequest->created_at->toIso8601String(),
        ];

        if ($this->packageChanged !== null) {
            $data['package_snapshot'] = $paymentRequest->package_snapshot;
            $data['package_changed'] = $this->packageChanged;
        }

        return $data;
    }
}
