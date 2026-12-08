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
            /**
             * Key of a field type from the field type list. Locked after the field is created.
             *
             * @example number
             */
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
            /** Label by language. Shown on the form and in filters. */
            'label' => ['required', 'array'],
            /**
             * Arabic label (required, Arabic letters, up to 100 characters). It must not clash with another visible field above or below this category.
             *
             * @example سنة الصنع
             */
            'label.ar' => [new ArabicRequired, 'max:100'],
            /**
             * English label (optional, up to 100 characters).
             *
             * @example Year
             */
            'label.en' => ['nullable', 'string', 'max:100'],
            /** Placeholder by language (optional). */
            'placeholder' => ['nullable', 'array'],
            /**
             * Arabic placeholder (up to 255 characters).
             *
             * @example مثال: 2020
             */
            'placeholder.ar' => ['nullable', 'string', 'max:255'],
            /**
             * English placeholder (up to 255 characters).
             *
             * @example Example: 2020
             */
            'placeholder.en' => ['nullable', 'string', 'max:255'],
            /**
             * Whether an ad must fill this field. Applies at the next validation; saved ads are not touched.
             *
             * @example true
             */
            'is_required' => ['nullable', 'boolean'],
            /**
             * Whether the field can be used as a filter. Allowed only for number, single choice, multiple choice and yes or no.
             *
             * @example true
             */
            'is_filterable' => ['nullable', 'boolean'],
            /**
             * Settings of the type, only the names the type lists: number `min`, `max` (not below `min`), `decimals` 0 to 2; images `max_files`, `max_size_mb`; video `mode` (`upload`, `link` or `both`, required on add), `max_files`, `max_size_mb`.
             *
             * @example {"min": 1990, "max": 2026, "decimals": 0}
             *
             * @var array<string, mixed>
             */
            'settings' => ['nullable', 'array'],
        ];
    }
}
