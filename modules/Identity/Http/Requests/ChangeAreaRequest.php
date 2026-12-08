<?php

namespace Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChangeAreaRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Id of a visible area from the public locations list, or null to clear the area. Must be present.
             *
             * @example 28
             */
            'area_id' => ['present', 'nullable', 'integer', 'min:1'],
        ];
    }
}
