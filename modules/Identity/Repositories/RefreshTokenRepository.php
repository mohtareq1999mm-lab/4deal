<?php

namespace Modules\Identity\Repositories;

use Modules\Identity\Models\User;

interface RefreshTokenRepository
{
    /**
     * Revokes every refresh token of the user except the session (family) that owns $currentToken.
     * Without a current token, every session is revoked.
     */
    public function revokeOtherSessions(User $user, ?string $currentToken): void;
}
