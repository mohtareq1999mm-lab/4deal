<?php

namespace Modules\Catalog\Http\Requests;

use App\Support\Validation\ArabicRequired;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Catalog\FieldTypes\FieldTypeRegistry;

class StoreCategoryFieldRequest extends FormRequest
{
    /**
     * Arabic label is required and English is optional. Settings are checked by the field type in the service.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'field_type' => ['required', 'string', Rule::in(app(FieldTypeRegistry::class)->keys())],
            ...$this->fieldRules(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function fieldRules(): array
    {
        return [
            'label' => ['required', 'array'],
            'label.ar' => [new ArabicRequired, 'max:100'],
            'label.en' => ['nullable', 'string', 'max:100'],
            'placeholder' => ['nullable', 'array'],
            'placeholder.ar' => ['nullable', 'string', 'max:255'],
            'placeholder.en' => ['nullable', 'string', 'max:255'],
            'is_required' => ['nullable', 'boolean'],
            'is_filterable' => ['nullable', 'boolean'],
            'settings' => ['nullable', 'array'],
        ];
    }
}
