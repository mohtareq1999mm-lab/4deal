<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HideCategoryRequest extends FormRequest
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
