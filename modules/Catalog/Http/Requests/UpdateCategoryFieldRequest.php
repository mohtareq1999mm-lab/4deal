<?php

namespace Modules\Catalog\Http\Requests;

class UpdateCategoryFieldRequest extends StoreCategoryFieldRequest
{
    /**
     * Same keys as adding, each optional, and the type is locked (D16): sending `field_type` is refused.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = ['field_type' => ['prohibited']];

        foreach ($this->fieldRules() as $key => $keyRules) {
            // label.ar is implicit: it runs only when a label is sent, and then it is required.
            if (! str_starts_with($key, 'label.')) {
                $rules[$key] = ['sometimes', ...$keyRules];
            } elseif ($this->has('label')) {
                $rules[$key] = $keyRules;
            }
        }

        return $rules;
    }
}
