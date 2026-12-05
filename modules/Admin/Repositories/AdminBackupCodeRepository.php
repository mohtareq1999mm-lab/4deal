<?php

namespace Modules\Admin\Repositories;

interface AdminBackupCodeRepository
{
    /**
     * Deletes every backup code of the Admin and stores the new hashes.
     *
     * @param  list<string>  $hashes
     */
    public function replaceFor(int $adminId, array $hashes): void;

    /**
     * One-time use: only a code that is still unused matches.
     *
     * @return bool True when the code existed, was unused and is now used.
     */
    public function consume(int $adminId, string $hash): bool;
}
