<?php

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FieldTypesEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWith(array $permissions): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    public function test_t_c_e2_02_06_field_types_endpoint_lists_types_with_settings(): void
    {
        $response = $this->actingAsAdminWith(['categories.manage'])->withHeader('Accept-Language', 'ar')->getJson('/api/v1/admin/field-types');

        $response->assertOk()->assertJsonCount(9, 'data');
        $response->assertJsonPath('data.2', ['key' => 'number', 'name' => 'رقم', 'settings' => ['min', 'max', 'decimals'], 'can_be_filterable' => true, 'has_options' => false]);
        $response->assertJsonPath('data.8', ['key' => 'video', 'name' => 'فيديو', 'settings' => ['mode', 'max_files', 'max_size_mb'], 'can_be_filterable' => false, 'has_options' => false]);
        $response->assertJsonPath('data.3.has_options', true);
        $response->assertJsonPath('data.5.key', 'boolean');
    }

    public function test_t_c_e2_02_06_field_types_endpoint_needs_the_permission(): void
    {
        $this->getJson('/api/v1/admin/field-types')->assertUnauthorized();
        $this->actingAsAdminWith(['settings.view'])->getJson('/api/v1/admin/field-types')->assertForbidden();
    }

    public function test_the_categories_manage_permission_has_an_arabic_label(): void
    {
        $this->assertDatabaseHas('permissions', ['name' => 'categories.manage', 'guard_name' => 'admin']);
        $this->assertSame('إدارة التصنيفات والحقول', trans('authorization::permissions.categories.manage', [], 'ar'));
    }
}
