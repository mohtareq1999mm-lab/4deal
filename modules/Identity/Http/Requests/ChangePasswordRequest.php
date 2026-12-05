<?php

namespace Modules\Identity\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Modules\Identity\Support\CommonPasswords;
use Modules\Identity\Support\MobileNumber;

class ChangePasswordRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:255'],
            'password' => [
                'required', 'string', 'max:255',
                Password::min(8)->uncompromised(),
                fn (string $attribute, mixed $value, Closure $fail) => $this->passwordIsWeak((string) $value) ? $fail(__('errors.identity.common_password')) : null,
            ],
        ];
    }

    private function passwordIsWeak(string $password): bool
    {
        return CommonPasswords::contains($password) || MobileNumber::normalize($password) === $this->user('api')?->mobile;
    }
}
