<?php

namespace Modules\Identity\Actions;

use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Repositories\RefreshTokenRepository;
use Modules\Identity\Support\AccountState;

/**
 * Ends sessions. forAccount signs the account out everywhere: it revokes every refresh
 * token, rejects older access tokens through tokens_valid_after, and clears the status cache.
 */
class RevokeTokens
{
    public function __construct(private RefreshTokenRepository $refreshTokens) {}

    public function forAccount(Model $account): void
    {
        $this->refreshTokens->revokeAllFor($account);
        AccountState::forget($account);
    }

    public function forToken(string $plainToken): void
    {
        $this->refreshTokens->revokeFamilyOfToken($plainToken);
    }
}
