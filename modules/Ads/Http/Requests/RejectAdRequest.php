<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RejectAdRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Why the ad is rejected. The owner sees it.
             *
             * @example الصور غير واضحة
             */
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
