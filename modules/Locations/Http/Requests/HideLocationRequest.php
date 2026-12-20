<?php

namespace Modules\Locations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HideLocationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * Send true after the Admin has seen the live ads count, to hide anyway (Epic 7 D17). Default false.
             *
             * @example true
             */
            'confirm' => ['sometimes', 'boolean'],
        ];
    }
}
