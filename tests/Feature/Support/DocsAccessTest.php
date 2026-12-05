<?php

namespace Tests\Feature\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DocsAccessTest extends TestCase
{
    use RefreshDatabase;

    private function inProduction(): static
    {
        $this->app['env'] = 'production';

        return $this;
    }

    private function asAdmin(Admin $admin): static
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

    public function test_t_c_e1_22_07_docs_are_open_outside_production(): void
    {
        $this->getJson('/docs/api.json')->assertOk();
    }

    public function test_t_c_e1_22_08_production_refuses_a_guest(): void
    {
        $this->inProduction()->getJson('/docs/api.json')->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
    }

    public function test_t_c_e1_22_09_production_refuses_an_admin_without_docs_view(): void
    {
        $this->artisan('permissions:sync')->assertSuccessful();

        $this->inProduction()->asAdmin($this->adminWith(['audit.view']))
            ->getJson('/docs/api.json')->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    }

    public function test_t_c_e1_22_10_production_opens_for_an_admin_with_docs_view(): void
    {
        $this->artisan('permissions:sync')->assertSuccessful();

        $this->inProduction()->asAdmin($this->adminWith(['docs.view']))
            ->getJson('/docs/api.json')->assertOk()->assertJsonStructure(['openapi', 'paths']);
    }

    public function test_t_c_e1_22_11_docs_view_is_a_registered_permission(): void
    {
        $this->artisan('permissions:sync')->assertSuccessful();

        $this->assertDatabaseHas('permissions', ['name' => 'docs.view', 'guard_name' => 'admin']);
    }
}
