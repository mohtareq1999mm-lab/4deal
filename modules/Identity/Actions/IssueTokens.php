<?php

namespace Modules\Identity\Actions;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Identity\Repositories\RefreshTokenRepository;
use Modules\Identity\Support\TokenPair;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;
use PHPOpenSourceSaver\JWTAuth\JWTAuth;

/**
 * Issues a short-lived JWT plus an opaque refresh token. Only the hash of the
 * refresh token is stored. Rotation reuses the family and, for fixed sessions, the expiry.
 */
class IssueTokens
{
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function __construct(private RefreshTokenRepository $refreshTokens) {}

    public function handle(string $guard, Model&JWTSubject $account, ?string $familyId = null, ?CarbonInterface $expiresAt = null): TokenPair
    {
        $accessToken = app(JWTAuth::class)->fromUser($account);
        $refreshToken = Str::random(64);
        $expiresAt ??= now()->addDays(config("identity.sessions.$guard.days"));

        $this->refreshTokens->create([
            'family_id' => $familyId ?? (string) Str::uuid(),
            'subject_type' => $account->getMorphClass(),
            'subject_id' => $account->getKey(),
            'token_hash' => self::hash($refreshToken),
            'expires_at' => $expiresAt,
            'ip' => request()->ip(),
            'device' => mb_substr((string) request()->userAgent(), 0, 255) ?: null,
        ]);

        return new TokenPair($accessToken, app(JWTAuth::class)->factory()->getTTL() * 60, $refreshToken, $expiresAt);
    }
}
