<?php

namespace Tests\Integration\Authorization;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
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

    public function test_t_c_e8_07_08_sync_grants_content_manager_on_first_creation_only(): void
    {
        $role = Role::create(['name' => 'مدير محتوى', 'guard_name' => 'admin']);

        $this->artisan('permissions:sync')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['home.edit', 'pages.edit', 'pages.publish'], $role->fresh()->permissions->pluck('name')->all());
        $this->assertFalse($role->fresh()->hasPermissionTo('placements.manage'));
        $this->assertTrue(Role::findByName('super-admin', 'admin')->hasPermissionTo('placements.manage'));

        $role->revokePermissionTo('pages.publish');
        $this->artisan('permissions:sync')->assertSuccessful();

        $this->assertFalse($role->fresh()->hasPermissionTo('pages.publish'));
    }

    public function test_t_c_e8_07_09_sync_warns_and_succeeds_when_the_role_is_missing(): void
    {
        Log::spy();

        $this->artisan('permissions:sync')
            ->expectsOutputToContain('مدير محتوى')
            ->assertSuccessful();

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'مدير محتوى'))->once();
        $this->assertTrue(Permission::where('name', 'pages.edit')->exists());
    }
}
