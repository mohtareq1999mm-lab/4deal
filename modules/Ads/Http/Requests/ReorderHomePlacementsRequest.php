<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReorderHomePlacementsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Every current placement id, in the new slider order.
             *
             * @example [12, 9, 15]
             */
            'ids' => ['present', 'array'],
            'ids.*' => ['integer', 'min:1'],
        ];
    }
}
