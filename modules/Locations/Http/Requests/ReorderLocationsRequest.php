<?php

namespace Modules\Locations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReorderLocationsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Id of the governorate whose areas are ordered. Null or missing means the governorates.
             *
             * @example 5
             */
            'parent_id' => ['nullable', 'integer', 'exists:locations,id'],
            /**
             * Exactly the current location ids under that parent, in the new order.
             *
             * @example [29, 28, 30]
             */
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct'],
        ];
    }
}
