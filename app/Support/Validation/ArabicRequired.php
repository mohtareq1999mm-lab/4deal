<?php

namespace App\Support\Validation;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The Arabic version of Admin-entered translatable content (E1-07 criterion 4): present, text, with Arabic letters.
 * Fails with validation.arabic_required. English stays optional, so it needs no rule here.
 */
class ArabicRequired implements ValidationRule
{
    /** Run even when the value is missing or empty. */
    public bool $implicit = true;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/\p{Arabic}/u', $value) !== 1) {
            throw new ApiException(ErrorCode::ArabicRequired, [$attribute => [ErrorCode::ArabicRequired->message()]]);
        }
    }
}
