<?php

namespace Modules\Settings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReorderHomeSectionsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Every section id, in the order the page shows them.
             *
             * @example [4, 2, 3, 1]
             */
            'order' => ['present', 'array'],
            'order.*' => ['integer', 'min:1'],
        ];
    }
}
