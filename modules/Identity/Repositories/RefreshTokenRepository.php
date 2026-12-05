<?php

namespace Modules\Identity\Repositories;

use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Models\RefreshToken;
use Modules\Identity\Models\User;

interface RefreshTokenRepository
{
    /**
     * Revokes every refresh token of the user except the session (family) that owns $currentToken.
     * Without a current token, every session is revoked.
     */
    public function revokeOtherSessions(Model $account, ?string $currentToken): void;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): RefreshToken;

    /**
     * Revokes every open token of the account and sets tokens_valid_after, so older access tokens stop working.
     */
    public function revokeAllFor(Model $account): void;

    /**
     * Revokes the open tokens of the session (family) that owns the plain token. Unknown tokens do nothing.
     */
    public function revokeFamilyOfToken(string $plainToken): void;

    public function revokeFamily(string $familyId): void;

    /**
     * Locks the row for the rest of the transaction.
     */
    public function findForUpdate(string $plainToken): ?RefreshToken;

    /**
     * @param  class-string<Model>  $accountModel
     */
    public function findAccount(string $accountModel, int|string $id): ?Model;

    public function markReplaced(RefreshToken $token): void;
}
