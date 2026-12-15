<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MoveAdRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The leaf category to move the ad to. It must accept new ads.
             *
             * @example 15
             */
            'category_id' => ['required', 'integer', 'exists:categories,id'],
        ];
    }
}
