<?php

namespace Modules\Admin\Repositories;

use Modules\Admin\Models\AdminBackupCode;

class EloquentAdminBackupCodeRepository implements AdminBackupCodeRepository
{
    public function replaceFor(int $adminId, array $hashes): void
    {
        AdminBackupCode::where('admin_id', $adminId)->delete();

        foreach ($hashes as $hash) {
            AdminBackupCode::create(['admin_id' => $adminId, 'code_hash' => $hash]);
        }
    }

    public function consume(int $adminId, string $hash): bool
    {
        return AdminBackupCode::where('admin_id', $adminId)
            ->where('code_hash', $hash)
            ->whereNull('used_at')
            ->update(['used_at' => now()]) === 1;
    }
}
