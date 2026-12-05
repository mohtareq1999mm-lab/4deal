<?php

namespace Modules\Settings\Http\Requests;

use App\Support\Validation\ArabicRequired;
use Illuminate\Foundation\Http\FormRequest;

class SaveLegalDraftRequest extends FormRequest
{
    /**
     * Arabic is required and English is optional (E1-07 criterion 4).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'content' => ['required', 'array'],
            'content.ar' => [new ArabicRequired],
            'content.en' => ['nullable', 'string'],
        ];
    }
}
