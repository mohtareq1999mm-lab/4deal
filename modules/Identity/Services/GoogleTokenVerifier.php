<?php

namespace Modules\Identity\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Checks a Google ID token: signature against Google's cached public keys, then aud, iss, exp and email_verified.
 */
class GoogleTokenVerifier
{
    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    /**
     * @return array{sub: string, email: string}
     */
    public function verify(string $idToken): array
    {
        try {
            $claims = (array) JWT::decode($idToken, JWK::parseKeySet($this->keys(), 'RS256'));
        } catch (Throwable) {
            throw new ApiException(ErrorCode::GoogleTokenInvalid);
        }

        $audience = config('services.google.client_id');

        if (! $audience || ($claims['aud'] ?? null) !== $audience || ! in_array($claims['iss'] ?? null, self::ISSUERS, true)
            || ! is_string($claims['sub'] ?? null) || ! is_string($claims['email'] ?? null)) {
            throw new ApiException(ErrorCode::GoogleTokenInvalid);
        }

        // Google sends the flag as a boolean, or as the string "true" in some token formats.
        if (! in_array($claims['email_verified'] ?? false, [true, 'true'], true)) {
            throw new ApiException(ErrorCode::GoogleEmailUnverified);
        }

        return ['sub' => $claims['sub'], 'email' => mb_strtolower(trim($claims['email']))];
    }

    /**
     * @return array<string, mixed>
     */
    private function keys(): array
    {
        // shortcut: a key rotated inside the cache window fails until it expires; refetch on unknown kid if that hurts.
        return Cache::remember('google.jwks', config('services.google.jwks_cache_seconds'),
            fn () => Http::timeout(5)->get(config('services.google.jwks_url'))->throw()->json());
    }
}
