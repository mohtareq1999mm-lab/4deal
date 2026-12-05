<?php

namespace Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SuspendUserRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Why the account is suspended. Stored in the audit log. */
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
