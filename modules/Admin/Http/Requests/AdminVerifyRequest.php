<?php

namespace Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdminVerifyRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'challenge_id' => ['required', 'string', 'max:64'],
            'code' => ['required_without:backup_code', 'nullable', 'string', 'digits:6'],
            'backup_code' => ['required_without:code', 'nullable', 'string', 'max:32'],
        ];
    }
}
