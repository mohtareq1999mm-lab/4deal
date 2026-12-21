<?php

namespace Modules\Reviews\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Reviews\Enums\ReviewStatus;

class ReviewQueueRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Only reviews in this status.
             *
             * @example pending
             */
            'status' => ['nullable', Rule::enum(ReviewStatus::class)],
            /**
             * Only reviews of this ad.
             *
             * @example 42
             */
            'ad_id' => ['nullable', 'integer', 'min:1'],
            /**
             * Written on or after this Cairo date.
             *
             * @example 2026-12-01
             */
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            /**
             * Written on or before this Cairo date.
             *
             * @example 2026-12-31
             */
            'created_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:created_from'],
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
