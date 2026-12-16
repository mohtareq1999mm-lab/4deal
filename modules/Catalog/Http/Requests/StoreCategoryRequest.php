<?php

namespace Modules\Catalog\Http\Requests;

use App\Support\Validation\ArabicRequired;

class StoreCategoryRequest extends RenameCategoryRequest
{
    /**
     * Written out in full (not built from the parent) so the API reference can read each key's description.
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
             * @example هواتف ذكية
             */
            'name.ar' => [new ArabicRequired, 'max:100'],
            /**
             * English name (optional, up to 100 characters). Empty means the Arabic name shows.
             *
             * @example Smartphones
             */
            'name.en' => ['nullable', 'string', 'max:100'],
            /** Image file (multipart). JPG, PNG or WebP by file content, up to 2 MB. */
            'image' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'],
            /**
             * Id of the parent category. Null or missing makes a main category.
             *
             * @example 3
             */
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            /** Restricted category: free ads are refused in it and under it. Default false. */
            'restricted' => ['sometimes', 'boolean'],
        ];
    }
}
