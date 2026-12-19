<?php

namespace Modules\Coupons\Http\Requests;

use App\Support\Time\BusinessTime;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateCouponBatchRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * A partner that is not hidden.
             *
             * @example 1
             */
            'partner_id' => ['required', 'integer', Rule::exists('partners', 'id')->where('is_hidden', false)],
            /**
             * Batch name, up to 100 characters.
             *
             * @example Summer deal
             */
            'name' => ['required', 'string', 'max:100'],
            /**
             * How many coupons to make, 1 to 10,000.
             *
             * @example 1000
             */
            'quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            /**
             * Exactly 3 capital letters.
             *
             * @example KFC
             */
            'prefix' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            /**
             * Random digits after the prefix, 6 to 12 (default 6).
             *
             * @example 8
             */
            'digits' => ['sometimes', 'integer', 'min:6', 'max:12'],
            /**
             * `percent` (1 to 100) or `fixed` (EGP, at least 1).
             *
             * @example percent
             */
            'discount_type' => ['required', Rule::in(['percent', 'fixed'])],
            /**
             * The discount: a percentage from 1 to 100, or whole EGP.
             *
             * @example 20
             */
            'discount_value' => ['required', 'integer', 'min:1', Rule::when($this->input('discount_type') === 'percent', 'max:100')],
            /**
             * First day, a Cairo date.
             *
             * @example 2026-12-21
             */
            'starts_at' => ['required', 'date_format:Y-m-d'],
            /**
             * Last day, a Cairo date, counted to 23:59:59. Not before the first day, not in the past.
             *
             * @example 2026-12-31
             */
            'ends_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_at', $this->notInThePast()],
            /**
             * How many times each coupon can be used (default 1).
             *
             * @example 3
             */
            'uses_per_coupon' => ['sometimes', 'integer', 'min:1'],
            /**
             * At least one package the coupons apply to.
             *
             * @example [1, 2]
             */
            'package_ids' => ['required', 'array', 'min:1'],
            'package_ids.*' => ['integer', 'distinct', Rule::exists('packages', 'id')],
        ];
    }

    /**
     * The validated values with the defaults filled in.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return $this->validated() + ['digits' => 6, 'uses_per_coupon' => 1];
    }

    private function notInThePast(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && $value < app(BusinessTime::class)->now()->format('Y-m-d')) {
                $fail(__('validation.after_or_equal', ['attribute' => $attribute, 'date' => 'today']));
            }
        };
    }
}
