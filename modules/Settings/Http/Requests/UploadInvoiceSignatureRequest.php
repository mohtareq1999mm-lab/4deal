<?php

namespace Modules\Settings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadInvoiceSignatureRequest extends FormRequest
{
    /**
     * Type and size are checked by the service so a bad image answers settings.invalid_image.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['image' => ['required', 'file']];
    }
}
