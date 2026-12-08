<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReorderCategoriesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Id of the parent whose children are ordered. Null or missing means the main categories.
             *
             * @example 3
             */
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            /**
             * Exactly the current category ids under that parent, in the new order.
             *
             * @example [14, 12, 13]
             */
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct'],
        ];
    }
}
