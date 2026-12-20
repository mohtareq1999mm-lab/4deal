<?php

namespace Modules\Reviews\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewRequest extends FormRequest
{
    /**
     * The full review (Epic 9 D4). Editing replaces every field: an optional field left out is cleared.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Stars for the ad, 1 to 5.
             *
             * @example 5
             */
            'ad_stars' => ['required', 'integer', 'between:1,5'],
            /**
             * Stars for the advertiser, 1 to 5 (optional).
             *
             * @example 4
             */
            'advertiser_stars' => ['nullable', 'integer', 'between:1,5'],
            /**
             * Plain text comment (optional, up to 1000 characters).
             *
             * @example البائع محترم والمنتج كما في الوصف.
             */
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
