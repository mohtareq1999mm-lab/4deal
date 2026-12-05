<?php

namespace Modules\Identity\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Modules\Identity\Support\CommonPasswords;

class ResetPasswordRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'digits:6'],
            'password' => [
                'required', 'string', 'max:255',
                Password::min(8)->uncompromised(),
                fn (string $attribute, mixed $value, Closure $fail) => CommonPasswords::contains((string) $value) ? $fail(__('errors.identity.common_password')) : null,
            ],
        ];
    }
}
