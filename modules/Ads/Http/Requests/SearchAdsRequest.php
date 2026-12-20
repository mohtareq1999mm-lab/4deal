<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SearchAdsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The search word or words. Arabic spelling and digits are normalized. Empty: no keyword, the category page order (newest first).
             *
             * @example شقة للايجار
             */
            'q' => ['nullable', 'string', 'max:200'],
            /**
             * Page size, 1 to 100.
             *
             * @example 20
             */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            /**
             * @example 1
             */
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
