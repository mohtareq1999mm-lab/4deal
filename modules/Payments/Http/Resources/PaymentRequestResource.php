<?php

namespace Modules\Payments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Support\PaymentMethod;

/**
 * One payment request as its owner sees it: the frozen package name and amounts, the frozen method in the reader's
 * language. The proof path is never shown; the proof is streamed (D13).
 *
 * @property PaymentRequest $resource
 */
class PaymentRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $paymentRequest = $this->resource;
        $name = $paymentRequest->package_snapshot['name'] ?? [];

        return [
            'id' => $paymentRequest->id,
            'status' => $paymentRequest->status->value,
            'package_id' => $paymentRequest->package_id,
            'package_name' => ($name[app()->getLocale()] ?? null) ?: ($name['ar'] ?? ''),
            'method' => $paymentRequest->method === null ? null : PaymentMethod::fromArray($paymentRequest->method)->forLanguage(app()->getLocale()),
            'price' => $paymentRequest->price,
            'discount' => $paymentRequest->discount,
            'total' => $paymentRequest->total,
            'coupon_code' => $paymentRequest->coupon_code,
            'rejection_reason' => $paymentRequest->rejection_reason,
            'created_at' => $paymentRequest->created_at->toIso8601String(),
            'updated_at' => $paymentRequest->updated_at->toIso8601String(),
        ];
    }
}
