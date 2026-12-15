<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdLocationRemovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
        app(LocationTree::class)->forget();
    }

    private function manager(): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions(['locations.manage']);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    public function test_t_c_e3_07_08_location_used_by_an_ad_cannot_be_removed(): void
    {
        $area = Location::factory()->areaOf(Location::factory()->create())->create();
        $ad = Ad::factory()->live()->create(['area_id' => $area->id]);

        $this->manager()->deleteJson("/api/v1/admin/locations/{$area->id}")->assertConflict()->assertJsonPath('code', 'locations.in_use');
        $this->assertDatabaseHas('locations', ['id' => $area->id]);

        $ad->delete();
        $this->manager()->deleteJson("/api/v1/admin/locations/{$area->id}")->assertConflict()->assertJsonPath('code', 'locations.in_use');
    }

    public function test_an_unused_area_can_still_be_removed(): void
    {
        $area = Location::factory()->areaOf(Location::factory()->create())->create();
        Ad::factory()->live()->create();

        $this->manager()->deleteJson("/api/v1/admin/locations/{$area->id}")->assertOk();
        $this->assertDatabaseMissing('locations', ['id' => $area->id]);
    }
}
