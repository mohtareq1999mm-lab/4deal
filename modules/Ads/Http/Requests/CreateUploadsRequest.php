<?php

namespace Modules\Ads\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateUploadsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The category the ad is for (a leaf subcategory).
             *
             * @example 12
             */
            'category_id' => ['required', 'integer', 'min:1'],
            /**
             * The images or video field the files are for, or null for the ad gallery.
             *
             * @example null
             */
            'field_id' => ['nullable', 'integer', 'min:1'],
            /**
             * The subscription of a new paid ad, to check the count against its media limit; omit for a free ad.
             *
             * @example null
             */
            'subscription_id' => ['nullable', 'integer', 'min:1'],
            /**
             * The files planned for this field or the gallery. Count, size and format are checked against its limits.
             */
            'files' => ['required', 'array', 'max:50'],
            /**
             * `image` for the gallery and images fields, `video` for a video field.
             *
             * @example image
             */
            'files.*.kind' => ['required', 'string', 'in:image,video'],
            /**
             * File size in bytes.
             *
             * @example 1048576
             */
            'files.*.size' => ['required', 'integer', 'min:1'],
            /**
             * Content type: `image/jpeg`, `image/png`, `image/webp` or `video/mp4`.
             *
             * @example image/png
             */
            'files.*.mime' => ['required', 'string', 'max:100'],
        ];
    }
}
