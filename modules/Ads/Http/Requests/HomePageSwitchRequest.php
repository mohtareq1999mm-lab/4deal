<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HomePageSwitchRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * `true` shows the ad on the home page, `false` frees its place.
             *
             * @example true
             */
            'show_on_home_page' => ['required', 'boolean'],
        ];
    }
}
