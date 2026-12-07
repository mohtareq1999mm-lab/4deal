<?php

namespace Modules\Catalog\Http\Requests;

class StoreCategoryRequest extends RenameCategoryRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + (new CategoryImageRequest)->rules() + ['parent_id' => ['nullable', 'integer', 'exists:categories,id']];
    }
}
