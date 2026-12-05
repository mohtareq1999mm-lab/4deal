<?php

namespace Modules\Identity\Repositories;

use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Actions\IssueTokens;
use Modules\Identity\Models\RefreshToken;
use Modules\Identity\Models\User;

class EloquentRefreshTokenRepository implements RefreshTokenRepository
{
    public function revokeOtherSessions(Model $account, ?string $currentToken): void
    {
        $family = $currentToken ? RefreshToken::where('token_hash', RefreshToken::hash($currentToken))->value('family_id') : null;

        RefreshToken::where('subject_type', $account->getMorphClass())->where('subject_id', $account->getKey())
            ->whereNull('revoked_at')
            ->when($family, fn ($query) => $query->where('family_id', '!=', $family))
            ->update(['revoked_at' => now()]);
    }

    public function create(array $attributes): RefreshToken
    {
        return RefreshToken::create($attributes);
    }

    public function revokeAllFor(Model $account): void
    {
        RefreshToken::where('subject_type', $account->getMorphClass())->where('subject_id', $account->getKey())
            ->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $account->forceFill(['tokens_valid_after' => now()])->save();
    }

    public function revokeFamilyOfToken(string $plainToken): void
    {
        $family = RefreshToken::where('token_hash', RefreshToken::hash($plainToken))->value('family_id');

        if ($family) {
            $this->revokeFamily($family);
        }
    }

    public function revokeFamily(string $familyId): void
    {
        RefreshToken::where('family_id', $familyId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    public function findForUpdate(string $plainToken): ?RefreshToken
    {
        return RefreshToken::where('token_hash', RefreshToken::hash($plainToken))->lockForUpdate()->first();
    }

    public function findAccount(string $accountModel, int|string $id): ?Model
    {
        return $accountModel::find($id);
    }

    public function markReplaced(RefreshToken $token): void
    {
        $token->replaced_at ??= now();
        $token->save();
    }
}
