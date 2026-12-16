<?php

namespace Modules\Payments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Payments\Enums\PaymentRequestStatus;

class ListPaymentRequestsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(PaymentRequestStatus::class)],
            'package_id' => ['nullable', 'integer', 'min:1'],
            'method_id' => ['nullable', 'string', 'max:36'],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * The filters the repository takes; the status defaults to `pending`.
     *
     * @return array{status: PaymentRequestStatus, package_id?: int|null, method_id?: string|null, user_id?: int|null, from?: string|null, to?: string|null}
     */
    public function filters(): array
    {
        return [
            'status' => PaymentRequestStatus::tryFrom((string) $this->input('status')) ?? PaymentRequestStatus::Pending,
            'package_id' => $this->filled('package_id') ? $this->integer('package_id') : null,
            'method_id' => $this->filled('method_id') ? (string) $this->input('method_id') : null,
            'user_id' => $this->filled('user_id') ? $this->integer('user_id') : null,
            'from' => $this->filled('from') ? (string) $this->input('from') : null,
            'to' => $this->filled('to') ? (string) $this->input('to') : null,
        ];
    }
}
