<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Ads\Enums\ReviewType;

class ReviewQueueRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Only this kind of item.
             *
             * @example edit
             */
            'type' => ['nullable', Rule::enum(ReviewType::class)],
            /**
             * A category and all its subcategories.
             *
             * @example 12
             */
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            /**
             * Ads whose area is in this governorate.
             *
             * @example 3
             */
            'governorate_id' => ['nullable', 'integer', 'exists:locations,id'],
            /**
             * Ads in this area.
             *
             * @example 30
             */
            'area_id' => ['nullable', 'integer', 'exists:locations,id'],
            /**
             * Submitted on or after this Cairo date.
             *
             * @example 2026-12-01
             */
            'submitted_from' => ['nullable', 'date_format:Y-m-d'],
            /**
             * Submitted on or before this Cairo date.
             *
             * @example 2026-12-31
             */
            'submitted_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:submitted_from'],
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
