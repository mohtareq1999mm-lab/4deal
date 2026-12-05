<?php

namespace Modules\Authorization\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Audit\Actions\AuditLogger;
use Modules\Authorization\PermissionRegistry;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

#[Signature('permissions:sync')]
#[Description('Save every module permission and give all of them to the super-admin role. Run on every deploy.')]
class SyncPermissionsCommand extends Command
{
    public function handle(PermissionRegistry $registry, AuditLogger $audit): int
    {
        DB::transaction(function () use ($registry, $audit): void {
            $created = [];

            foreach ($registry->all() as $name) {
                if (Permission::findOrCreate($name, 'admin')->wasRecentlyCreated) {
                    $created[] = $name;
                }
            }

            $role = Role::query()->firstOrCreate(['name' => 'super-admin', 'guard_name' => 'admin']);
            $role->syncPermissions(Permission::where('guard_name', 'admin')->get());

            if ($created !== []) {
                $audit->log('permissions.synced', $role, new: ['permissions' => $created]);
            }

            $this->info(count($created).' new permissions. super-admin holds all.');
        });

        return self::SUCCESS;
    }
}
