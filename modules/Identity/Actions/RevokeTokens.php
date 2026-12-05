<?php

namespace Modules\Identity\Actions;

use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Models\RefreshToken;
use Modules\Identity\Support\AccountState;

/**
 * Ends sessions. forAccount signs the account out everywhere: it revokes every refresh
 * token, rejects older access tokens through tokens_valid_after, and clears the status cache.
 */
class RevokeTokens
{
    public function forAccount(Model $account): void
    {
        RefreshToken::where('subject_type', $account->getMorphClass())->where('subject_id', $account->getKey())
            ->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $account->forceFill(['tokens_valid_after' => now()])->save();
        AccountState::forget($account);
    }

    public function forToken(string $plainToken): void
    {
        $family = RefreshToken::where('token_hash', IssueTokens::hash($plainToken))->value('family_id');

        if ($family) {
            RefreshToken::where('family_id', $family)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        }
    }
}
