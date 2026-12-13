<?php

namespace Modules\Locations\Http\Requests;

use App\Support\Validation\ArabicRequired;
use Illuminate\Foundation\Http\FormRequest;

class RenameLocationRequest extends FormRequest
{
    /**
     * Arabic is required and English is optional (the Arabic name shows when it is missing).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Names by language. */
            'name' => ['required', 'array'],
            /**
             * Arabic name (required, must contain Arabic letters, up to 100 characters).
             *
             * @example مدينة نصر
             */
            'name.ar' => [new ArabicRequired, 'max:100'],
            /**
             * English name (optional, up to 100 characters). Empty means the Arabic name shows.
             *
             * @example Nasr City
             */
            'name.en' => ['nullable', 'string', 'max:100'],
        ];
    }
}
