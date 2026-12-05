<?php

namespace Tests\Feature\Authorization;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
    }

    /** The app instance is shared by all requests of a test; production gets fresh guards per request. */
    private function actingAsAdmin(Admin $admin): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions): Admin
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);

        return Admin::factory()->create()->assignRole($role);
    }

    private function superAdmin(): Admin
    {
        return Admin::factory()->create()->assignRole('super-admin');
    }

    public function test_t_c_e1_04_02_admin_creates_role_with_arabic_name(): void
    {
        $admin = $this->adminWith(['roles.manage']);

        $this->actingAsAdmin($admin)->postJson('/api/v1/admin/roles', ['name' => 'مشرف المحتوى'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'مشرف المحتوى');

        $this->actingAsAdmin($admin)->postJson('/api/v1/admin/roles', ['name' => 'Moderator'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation.failed');

        $this->assertDatabaseHas('roles', ['name' => 'مشرف المحتوى', 'guard_name' => 'admin']);
    }

    public function test_roles_can_be_listed_updated_and_deleted(): void
    {
        $admin = $this->adminWith(['roles.manage']);
        $role = Role::create(['name' => 'دور قديم', 'guard_name' => 'admin']);

        $this->actingAsAdmin($admin)->getJson('/api/v1/admin/roles')->assertOk()->assertJsonFragment(['name' => 'دور قديم']);
        $this->actingAsAdmin($admin)->putJson("/api/v1/admin/roles/{$role->id}", ['name' => 'دور جديد'])
            ->assertOk()->assertJsonPath('data.name', 'دور جديد');
        $this->actingAsAdmin($admin)->deleteJson("/api/v1/admin/roles/{$role->id}")->assertNoContent();

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_t_c_e1_04_03_permissions_are_sum_of_roles(): void
    {
        $admin = $this->adminWith(['audit.view']);
        $admin->assignRole($this->adminWith(['settings.manage'])->roles->first());

        $names = $this->actingAsAdmin($admin)->getJson('/api/v1/admin/me/permissions')->assertOk()->json('data.permissions');

        $this->assertEqualsCanonicalizing(['audit.view', 'settings.manage'], $names);
    }

    public function test_t_c_e1_04_04_admin_without_permission_gets_403_envelope(): void
    {
        $admin = $this->adminWith(['audit.view']);

        $this->actingAsAdmin($admin)->getJson('/api/v1/admin/roles')
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'auth.forbidden')
            ->assertJsonStructure(['message', 'errors', 'request_id']);
    }

    public function test_t_c_e1_04_05_me_permissions_lists_permissions(): void
    {
        $this->actingAsAdmin($this->superAdmin())->getJson('/api/v1/admin/me/permissions')
            ->assertOk()
            ->assertJsonFragment(['roles.manage']);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withoutToken()->getJson('/api/v1/admin/me/permissions')->assertUnauthorized();
    }

    public function test_t_c_e1_04_07_role_change_takes_effect_immediately(): void
    {
        $admin = $this->adminWith(['roles.manage']);
        $manager = $this->superAdmin();
        $role = $admin->roles->first();

        $this->actingAsAdmin($admin)->getJson('/api/v1/admin/roles')->assertOk();

        $this->actingAsAdmin($manager)->putJson("/api/v1/admin/roles/{$role->id}/permissions", ['permissions' => ['audit.view']])->assertOk();

        $this->actingAsAdmin($admin)->getJson('/api/v1/admin/roles')->assertForbidden();
    }

    public function test_t_c_e1_04_08_cannot_edit_own_roles(): void
    {
        $admin = $this->adminWith(['admins.assign_roles']);
        $role = Role::create(['name' => 'دور', 'guard_name' => 'admin']);

        $this->actingAsAdmin($admin)->putJson("/api/v1/admin/admins/{$admin->id}/roles", ['roles' => [$role->id]])
            ->assertForbidden()
            ->assertJsonPath('code', 'authz.cannot_edit_own_roles');
    }

    public function test_t_c_e1_04_09_cannot_grant_unheld_permission(): void
    {
        $actor = $this->adminWith(['admins.assign_roles', 'roles.manage']);
        $target = Admin::factory()->create();
        $strong = Role::create(['name' => 'قوي', 'guard_name' => 'admin'])->givePermissionTo('audit.view');

        $this->actingAsAdmin($actor)->putJson("/api/v1/admin/admins/{$target->id}/roles", ['roles' => [$strong->id]])
            ->assertForbidden()
            ->assertJsonPath('code', 'authz.cannot_grant_unheld_permission');

        $weak = Role::create(['name' => 'ضعيف', 'guard_name' => 'admin']);
        $this->actingAsAdmin($actor)->putJson("/api/v1/admin/roles/{$weak->id}/permissions", ['permissions' => ['audit.view']])
            ->assertForbidden()
            ->assertJsonPath('code', 'authz.cannot_grant_unheld_permission');

        $this->assertFalse($target->fresh()->hasRole($strong));
        $this->assertFalse($weak->fresh()->hasPermissionTo('audit.view'));
    }

    public function test_t_c_e1_04_10_last_super_admin_cannot_be_removed_or_demoted(): void
    {
        $actor = $this->adminWith(['admins.assign_roles', 'roles.manage']);
        $only = $this->superAdmin();

        $this->actingAsAdmin($actor)->putJson("/api/v1/admin/admins/{$only->id}/roles", ['roles' => []])
            ->assertStatus(409)
            ->assertJsonPath('code', 'authz.last_super_admin');
        $this->assertTrue($only->fresh()->hasRole('super-admin'));

        $superRole = Role::findByName('super-admin', 'admin');
        $this->actingAsAdmin($actor)->deleteJson("/api/v1/admin/roles/{$superRole->id}")
            ->assertForbidden()
            ->assertJsonPath('code', 'authz.role_locked');

        $second = $this->superAdmin();
        $this->actingAsAdmin($second)->putJson("/api/v1/admin/admins/{$only->id}/roles", ['roles' => []])->assertOk();
        $this->assertFalse($only->fresh()->hasRole('super-admin'));
    }

    public function test_t_c_e1_04_11_role_management_is_separate_permission(): void
    {
        $admin = $this->adminWith(['admins.assign_roles']);

        $this->actingAsAdmin($admin)->getJson('/api/v1/admin/roles')->assertForbidden();
        $this->actingAsAdmin($admin)->getJson('/api/v1/admin/permissions')->assertForbidden();
        $this->assertTrue(Role::findByName('super-admin', 'admin')->hasPermissionTo('roles.manage'));
    }

    public function test_permissions_list_has_arabic_display_names(): void
    {
        $this->actingAsAdmin($this->adminWith(['roles.manage']))->getJson('/api/v1/admin/permissions')
            ->assertOk()
            ->assertJsonFragment(['name' => 'roles.manage']);

        $this->assertNotSame('authorization::permissions.roles.manage', trans('authorization::permissions.roles.manage', [], 'ar'));
    }

    public function test_role_and_assignment_changes_are_audited(): void
    {
        $manager = $this->superAdmin();
        $target = Admin::factory()->create();

        $roleId = $this->actingAsAdmin($manager)->postJson('/api/v1/admin/roles', ['name' => 'مراجع'])->json('data.id');
        $this->actingAsAdmin($manager)->putJson("/api/v1/admin/roles/{$roleId}", ['name' => 'مراجع أول'])->assertOk();
        $this->actingAsAdmin($manager)->putJson("/api/v1/admin/roles/{$roleId}/permissions", ['permissions' => ['audit.view']])->assertOk();
        $this->actingAsAdmin($manager)->putJson("/api/v1/admin/admins/{$target->id}/roles", ['roles' => [$roleId]])->assertOk();
        $this->actingAsAdmin($manager)->deleteJson("/api/v1/admin/roles/{$roleId}")->assertNoContent();

        foreach (['role.created', 'role.updated', 'role.permissions_changed', 'admin.roles_changed', 'role.deleted'] as $action) {
            $this->assertTrue(AuditEntry::where('event', $action)->where('actor_id', $manager->id)->exists(), $action);
        }
    }

    public function test_unknown_permission_name_is_rejected(): void
    {
        $role = Role::create(['name' => 'دور', 'guard_name' => 'admin']);

        $this->actingAsAdmin($this->superAdmin())->putJson("/api/v1/admin/roles/{$role->id}/permissions", ['permissions' => ['nope.nope']])
            ->assertStatus(422);
        $this->assertSame(0, Permission::where('name', 'nope.nope')->count());
    }
}
