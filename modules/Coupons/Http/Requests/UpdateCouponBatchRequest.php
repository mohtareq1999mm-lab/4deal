<?php

namespace Modules\Coupons\Http\Requests;

use App\Support\Time\BusinessTime;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\Coupons\Models\CouponBatch;

/**
 * Only the name and the end date change after creation (D10); any other field is a 422.
 */
class UpdateCouponBatchRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * New name, up to 100 characters.
             *
             * @example Winter deal
             */
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            /**
             * New last day, a Cairo date. Not before the first day, not in the past.
             *
             * @example 2027-01-15
             */
            'ends_at' => ['sometimes', 'required', 'date_format:Y-m-d', $this->validEndDate()],
        ];
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_keys(array_diff_key($this->all(), array_flip(['name', 'ends_at']))) as $field) {
                $validator->errors()->add((string) $field, __('validation.prohibited', ['attribute' => $field]));
            }
        }];
    }

    private function validEndDate(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            /** @var CouponBatch $batch */
            $batch = $this->route('batch');
            $time = app(BusinessTime::class);

            if (is_string($value) && ($value < $time->now()->format('Y-m-d') || $value < $time->local($batch->starts_at)->format('Y-m-d'))) {
                $fail(__('validation.after_or_equal', ['attribute' => $attribute, 'date' => 'today']));
            }
        };
    }
}
