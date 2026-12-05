<?php

namespace Modules\Identity\Repositories;

use Modules\Identity\Actions\IssueTokens;
use Modules\Identity\Models\RefreshToken;
use Modules\Identity\Models\User;

class EloquentRefreshTokenRepository implements RefreshTokenRepository
{
    public function revokeOtherSessions(User $user, ?string $currentToken): void
    {
        $family = $currentToken ? RefreshToken::where('token_hash', IssueTokens::hash($currentToken))->value('family_id') : null;

        RefreshToken::where('subject_type', $user->getMorphClass())->where('subject_id', $user->getKey())
            ->whereNull('revoked_at')
            ->when($family, fn ($query) => $query->where('family_id', '!=', $family))
            ->update(['revoked_at' => now()]);
    }
}
