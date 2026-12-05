<?php

namespace Modules\Identity\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Modules\Identity\Http\Requests\Concerns\CleansMobile;
use Modules\Identity\Support\CommonPasswords;
use Modules\Identity\Support\MobileNumber;

class RegisterRequest extends FormRequest
{
    use CleansMobile;

    protected function prepareForValidation(): void
    {
        $this->cleanMobile();

        $email = $this->input('email');

        $this->merge(['email' => is_string($email) ? mb_strtolower(trim($email)) : $email]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'mobile' => ['required', 'string', 'regex:'.MobileNumber::PATTERN],
            'password' => [
                'required', 'string', 'max:255',
                Password::min(8)->uncompromised(),
                fn (string $attribute, mixed $value, Closure $fail) => $this->passwordIsWeak((string) $value) ? $fail(__('errors.identity.common_password')) : null,
            ],
            'accepted_terms' => ['required', 'accepted'],
            'captcha_token' => ['required', 'string', 'max:2048'],
            'locale' => ['nullable', 'in:ar,en'],
        ];
    }

    private function passwordIsWeak(string $password): bool
    {
        return CommonPasswords::contains($password) || MobileNumber::normalize($password) === $this->input('mobile');
    }
}
