<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CategoryImageRequest extends FormRequest
{
    /**
     * JPG, PNG or WebP by file content, up to 2 MB.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['image' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048']];
    }
}
