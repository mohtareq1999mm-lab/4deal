<?php

namespace Modules\Identity\Http\Requests;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Modules\Identity\Support\CommonPasswords;
use Modules\Identity\Support\MobileNumber;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $mobile = $this->input('mobile');

        if (is_string($mobile) && MobileNumber::hasArabicDigits($mobile)) {
            throw new ApiException(ErrorCode::ArabicDigitsNotAllowed, ['mobile' => [ErrorCode::ArabicDigitsNotAllowed->message()]]);
        }

        $email = $this->input('email');

        $this->merge([
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
            'mobile' => is_string($mobile) ? (MobileNumber::normalize($mobile) ?? $mobile) : $mobile,
        ]);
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
