<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Ads\Enums\AdStatus;

class ListAdsForAdminRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Only ads in this status.
             *
             * @example pending
             */
            'status' => ['nullable', Rule::enum(AdStatus::class)],
            /**
             * Only ads in exactly this category.
             *
             * @example 12
             */
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            /**
             * Only ads in this area.
             *
             * @example 30
             */
            'area_id' => ['nullable', 'integer', 'exists:locations,id'],
            /**
             * Only ads of this user.
             *
             * @example 7
             */
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            /**
             * Page size, 1 to 100.
             *
             * @example 15
             */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            /**
             * @example 1
             */
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
