<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MoveCategoryRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Id of the new parent. Must be present; null moves the category to the top (main category).
             *
             * @example 3
             */
            'parent_id' => ['present', 'nullable', 'integer', 'exists:categories,id'],
        ];
    }
}
