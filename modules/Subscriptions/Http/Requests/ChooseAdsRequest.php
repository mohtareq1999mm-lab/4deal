<?php

namespace Modules\Subscriptions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChooseAdsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The stopped ads that come back, at most as many as the subscription has free places. Every other stopped ad that passed the checks is deleted.
             *
             * @example [31, 32]
             */
            'ad_ids' => ['required', 'array', 'min:1'],
            'ad_ids.*' => ['integer', 'min:1', 'distinct'],
        ];
    }
}
