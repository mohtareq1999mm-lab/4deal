<?php

namespace App\Support\Api;

/**
 * Stable API error codes. Values never change; the frontend depends on them.
 */
enum ErrorCode: string
{
    case ValidationFailed = 'validation.failed';
    case ArabicRequired = 'validation.arabic_required';
    case Unauthenticated = 'auth.unauthenticated';
    case Forbidden = 'auth.forbidden';
    case NotFound = 'http.not_found';
    case MethodNotAllowed = 'http.method_not_allowed';
    case TooManyRequests = 'http.too_many_requests';
    case SettingsUnknownKey = 'settings.unknown_key';
    case LegalVersionLocked = 'legal.version_locked';
    case ServerError = 'server.error';

    public function status(): int
    {
        return match ($this) {
            self::ValidationFailed, self::ArabicRequired, self::SettingsUnknownKey => 422,
            self::LegalVersionLocked => 409,
            self::Unauthenticated => 401,
            self::Forbidden => 403,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::TooManyRequests => 429,
            self::ServerError => 500,
        };
    }

    public function message(): string
    {
        return __('errors.'.$this->value);
    }
}
