<?php

namespace Tests\Integration\Authorization;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Audit\Models\AuditEntry;
use Modules\Authorization\PermissionRegistry;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PermissionsSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e1_04_12_permissions_sync_gives_new_permissions_to_super_admin(): void
    {
        $this->artisan('permissions:sync')->assertSuccessful();
        $role = Role::findByName('super-admin', 'admin');

        $this->assertEqualsCanonicalizing((new PermissionRegistry)->all(), $role->permissions->pluck('name')->all());

        Permission::where('name', 'audit.view')->delete();
        $this->artisan('permissions:sync')->assertSuccessful();

        $this->assertTrue(Role::findByName('super-admin', 'admin')->hasPermissionTo('audit.view'));
        $this->assertSame(2, AuditEntry::where('event', 'permissions.synced')->count());
    }
}
