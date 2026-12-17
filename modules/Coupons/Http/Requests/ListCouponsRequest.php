<?php

namespace Modules\Coupons\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Coupons\Enums\CouponStatus;

class ListCouponsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'partner_id' => ['nullable', 'integer', 'min:1'],
            'batch_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(CouponStatus::class)],
        ];
    }

    public function partnerId(): ?int
    {
        return $this->filled('partner_id') ? $this->integer('partner_id') : null;
    }

    public function batchId(): ?int
    {
        return $this->filled('batch_id') ? $this->integer('batch_id') : null;
    }

    public function status(): ?CouponStatus
    {
        return CouponStatus::tryFrom((string) $this->input('status'));
    }
}
