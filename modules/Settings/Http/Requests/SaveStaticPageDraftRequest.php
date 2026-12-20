<?php

namespace Modules\Settings\Http\Requests;

use App\Support\Validation\ArabicRequired;
use Illuminate\Foundation\Http\FormRequest;

class SaveStaticPageDraftRequest extends FormRequest
{
    /**
     * Arabic is required and English is optional (Epic 8 D12).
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
