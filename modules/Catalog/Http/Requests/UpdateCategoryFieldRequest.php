<?php

namespace Modules\Catalog\Http\Requests;

use App\Support\Validation\ArabicRequired;

class UpdateCategoryFieldRequest extends StoreCategoryFieldRequest
{
    /**
     * Same keys as adding, each optional, and the type is locked (D16): sending `field_type` is refused. Written out in
     * full so the API reference can read each key's description; `label.ar` and `label.en` are checked only when a
     * label is sent, and then Arabic is required.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Not allowed: the field type is locked after the field is created. */
            'field_type' => ['prohibited'],
            /** Label by language. Send both languages you want to keep. */
            'label' => ['sometimes', 'required', 'array'],
            /**
             * Arabic label (required when `label` is sent, Arabic letters, up to 100 characters). It must not clash with another visible field above or below this category.
             *
             * @example سنة الصنع
             */
            'label.ar' => ['exclude_without:label', new ArabicRequired, 'max:100'],
            /**
             * English label (optional, up to 100 characters).
             *
             * @example Year
             */
            'label.en' => ['nullable', 'string', 'max:100'],
            /** Placeholder by language. */
            'placeholder' => ['sometimes', 'nullable', 'array'],
            /**
             * Arabic placeholder (up to 255 characters).
             *
             * @example مثال: 2020
             */
            'placeholder.ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            /**
             * English placeholder (up to 255 characters).
             *
             * @example Example: 2020
             */
            'placeholder.en' => ['sometimes', 'nullable', 'string', 'max:255'],
            /**
             * Whether an ad must fill this field. Applies at the next validation; saved ads are not touched.
             *
             * @example false
             */
            'is_required' => ['sometimes', 'nullable', 'boolean'],
            /**
             * Whether the field can be used as a filter. Allowed only for number, single choice, multiple choice and yes or no.
             *
             * @example true
             */
            'is_filterable' => ['sometimes', 'nullable', 'boolean'],
            /**
             * Settings to change. Merged over the saved settings: send only the names that change; a null value removes a name.
             *
             * @example {"max": 2027}
             *
             * @var array<string, mixed>
             */
            'settings' => ['sometimes', 'nullable', 'array'],
        ];
    }
}
