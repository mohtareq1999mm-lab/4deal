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
            'name' => ['required', 'array'],
            'name.ar' => [new ArabicRequired, 'max:100'],
            'name.en' => ['nullable', 'string', 'max:100'],
        ];
    }
}
