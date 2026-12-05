<?php

namespace Modules\Identity\Contracts;

/**
 * An account (Admin or User) that signs in with tokens and can be switched off.
 */
interface SessionAccount
{
    public function isActive(): bool;
}
