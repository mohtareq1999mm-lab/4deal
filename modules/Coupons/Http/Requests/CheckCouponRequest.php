<?php

namespace Modules\Coupons\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckCouponRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The package the user wants to buy. It must be on sale.
             *
             * @example 4
             */
            'package_id' => ['required', 'integer'],
            /**
             * The coupon code. Spaces are removed and letters are upper-cased before the check.
             *
             * @example ABC123456
             */
            'coupon_code' => ['required', 'string', 'max:50'],
        ];
    }
}
