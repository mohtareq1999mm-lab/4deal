<?php

namespace Modules\Settings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateBannerUploadRequest extends FormRequest
{
    /**
     * Size and format are checked against the image limits by the upload service.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * File size in bytes.
             *
             * @example 1048576
             */
            'size' => ['required', 'integer', 'min:1'],
            /**
             * Content type: `image/jpeg`, `image/png` or `image/webp`.
             *
             * @example image/png
             */
            'mime' => ['required', 'string', 'max:100'],
        ];
    }
}
