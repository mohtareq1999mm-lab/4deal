<?php

namespace Modules\Admin\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;

/**
 * Sets a new password. On the forced first change it also creates the backup codes.
 */
class ChangeAdminPassword
{
    public function __construct(private GenerateBackupCodes $backupCodes, private AuditLogger $audit) {}

    /**
     * @return list<string> backup codes, empty when this was not the forced first change
     */
    public function handle(Admin $admin, string $password): array
    {
        return DB::transaction(function () use ($admin, $password): array {
            $first = $admin->must_change_password;
            $admin->update(['password' => $password, 'must_change_password' => false]);
            $this->audit->log('admin.password_changed', $admin, actor: $admin);

            return $first ? $this->backupCodes->handle($admin) : [];
        });
    }
}
