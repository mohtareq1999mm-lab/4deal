<?php

namespace Modules\Payments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitPaymentRequestRequest extends FormRequest
{
    /**
     * The proof type (by its first bytes) and size are checked by the service, with the same 422.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The package to buy. It must be on sale.
             *
             * @example 4
             */
            'package_id' => ['required', 'integer'],
            /**
             * The `id` of an enabled payment method from `GET /payment-methods`. Required when the total is above 0, and not allowed (422) when the total is 0 after the coupon.
             *
             * @example 6f1d2c1e-1b0a-4d5e-9c53-0d1f5a7c9b21
             */
            'method_id' => ['nullable', 'string', 'max:36'],
            /**
             * The proof of payment: one JPG, PNG, WEBP or PDF file, up to 5 MB, checked by its content. Required when the total is above 0, and not allowed (422) when the total is 0 after the coupon.
             */
            'proof' => ['nullable', 'file'],
            /**
             * An optional coupon code. Spaces are removed and letters are upper-cased before the check. One coupon per request.
             *
             * @example ABC123456
             */
            'coupon_code' => ['nullable', 'string', 'max:50'],
        ];
    }
}
