<?php

namespace Modules\Authorization\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Authorization\Services\PermissionService;

#[Signature('permissions:sync')]
#[Description('Save every module permission and give all of them to the super-admin role. Run on every deploy.')]
class SyncPermissionsCommand extends Command
{
    public function handle(PermissionService $permissions): int
    {
        DB::transaction(function () use ($permissions): void {
            $created = $permissions->sync();

            $this->info(count($created).' new permissions. super-admin holds all.');

            foreach ($permissions->skippedRoles() as $role) {
                $this->warn("Role {$role} not found: default permissions were not granted to it.");
            }
        });

        return self::SUCCESS;
    }
}
