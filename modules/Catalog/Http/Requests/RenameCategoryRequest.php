<?php

namespace Modules\Catalog\Http\Requests;

use App\Support\Validation\ArabicRequired;
use Illuminate\Foundation\Http\FormRequest;

class RenameCategoryRequest extends FormRequest
{
    /**
     * Arabic is required and English is optional (the Arabic name shows when it is missing).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Names by language. Used for a category name and for a field option name. */
            'name' => ['required', 'array'],
            /**
             * Arabic name (required, must contain Arabic letters, up to 100 characters).
             *
             * @example هواتف ذكية
             */
            'name.ar' => [new ArabicRequired, 'max:100'],
            /**
             * English name (optional, up to 100 characters). Empty means the Arabic name shows.
             *
             * @example Smartphones
             */
            'name.en' => ['nullable', 'string', 'max:100'],
            /** Restricted category: free ads are refused in it and under it. Missing keeps the current value (false for a new category). */
            'restricted' => ['sometimes', 'boolean'],
        ];
    }
}
