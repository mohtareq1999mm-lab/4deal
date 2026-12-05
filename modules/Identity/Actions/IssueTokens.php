<?php

namespace Modules\Identity\Actions;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Identity\Models\RefreshToken;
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
    public function __construct(
        private RefreshTokenRepository $refreshTokens,
        private JWTAuth $jwt,
        private Request $request,
    ) {}

    public function handle(string $guard, Model&JWTSubject $account, ?string $familyId = null, ?CarbonInterface $expiresAt = null): TokenPair
    {
        $accessToken = $this->jwt->fromUser($account);
        $refreshToken = Str::random(64);
        $expiresAt ??= now()->addDays(config("identity.sessions.$guard.days"));

        $this->refreshTokens->create([
            'family_id' => $familyId ?? (string) Str::uuid(),
            'subject_type' => $account->getMorphClass(),
            'subject_id' => $account->getKey(),
            'token_hash' => RefreshToken::hash($refreshToken),
            'expires_at' => $expiresAt,
            'ip' => $this->request->ip(),
            'device' => mb_substr((string) $this->request->userAgent(), 0, 255) ?: null,
        ]);

        return new TokenPair($accessToken, $this->jwt->factory()->getTTL() * 60, $refreshToken, $expiresAt);
    }
}
