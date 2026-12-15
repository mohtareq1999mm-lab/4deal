<?php

namespace Tests\Feature\Locations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Ads\Support\AdLocationUsage;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Models\User;
use Modules\Identity\Support\UserLocationUsage;
use Modules\Locations\Contracts\LocationUsage;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LocationsEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
        app(LocationTree::class)->forget();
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

    private function manager(): static
    {
        return $this->actingAsAdminWith(['locations.manage']);
    }

    private function governorate(string $arabic = 'القاهرة', ?string $english = 'Cairo', int $position = 0): Location
    {
        return Location::factory()->create(['name' => ['ar' => $arabic, 'en' => $english], 'position' => $position]);
    }

    private function area(Location $governorate, string $arabic = 'مدينة نصر', ?string $english = 'Nasr City', int $position = 0): Location
    {
        return Location::factory()->areaOf($governorate)->create(['name' => ['ar' => $arabic, 'en' => $english], 'position' => $position]);
    }

    public function test_t_c_e2_07_01_admin_manages_governorates_and_areas(): void
    {
        $admin = $this->manager();

        $governorateId = $admin->postJson('/api/v1/admin/locations', ['name' => ['ar' => 'القاهرة', 'en' => 'Cairo']])
            ->assertCreated()->assertJsonPath('data.is_hidden', false)->assertJsonPath('data.parent_id', null)->json('data.id');
        $areaId = $admin->postJson('/api/v1/admin/locations', ['name' => ['ar' => 'مدينة نصر'], 'parent_id' => $governorateId])
            ->assertCreated()->assertJsonPath('data.name', ['ar' => 'مدينة نصر', 'en' => null])->json('data.id');

        $admin->patchJson("/api/v1/admin/locations/$areaId", ['name' => ['ar' => 'مصر الجديدة', 'en' => 'Heliopolis']])
            ->assertOk()->assertJsonPath('data.name.en', 'Heliopolis');

        $admin->getJson('/api/v1/admin/locations')->assertOk()
            ->assertJsonPath('data.0.id', $governorateId)
            ->assertJsonPath('data.0.areas.0.name.ar', 'مصر الجديدة');

        $admin->deleteJson("/api/v1/admin/locations/$areaId")->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.location_removed'));
        $admin->deleteJson("/api/v1/admin/locations/$governorateId")->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.location_removed'));
        $this->assertDatabaseCount('locations', 0);
    }

    public function test_t_c_e2_07_01_new_locations_go_last_and_reorder_changes_the_order(): void
    {
        $admin = $this->manager();
        $first = $admin->postJson('/api/v1/admin/locations', ['name' => ['ar' => 'الجيزة']])->json('data.id');
        $second = $admin->postJson('/api/v1/admin/locations', ['name' => ['ar' => 'القاهرة']])->json('data.id');

        $admin->putJson('/api/v1/admin/locations/reorder', ['parent_id' => null, 'ids' => [$second, $first]])->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.locations_reordered'));

        $admin->getJson('/api/v1/admin/locations')->assertJsonPath('data.0.id', $second)->assertJsonPath('data.1.id', $first);
    }

    public function test_t_c_e2_07_01_reorder_needs_exactly_the_current_siblings(): void
    {
        $admin = $this->manager();
        $cairo = $this->governorate();
        $giza = $this->governorate('الجيزة', 'Giza', 1);
        $area = $this->area($cairo);

        $admin->putJson('/api/v1/admin/locations/reorder', ['parent_id' => null, 'ids' => [$cairo->id]])
            ->assertUnprocessable()->assertJsonPath('code', 'validation.failed');
        $admin->putJson('/api/v1/admin/locations/reorder', ['parent_id' => null, 'ids' => [$cairo->id, $giza->id, $area->id]])
            ->assertUnprocessable()->assertJsonPath('code', 'validation.failed');
        $admin->putJson('/api/v1/admin/locations/reorder', ['parent_id' => null, 'ids' => [$cairo->id, $cairo->id]])
            ->assertUnprocessable();
        $admin->putJson('/api/v1/admin/locations/reorder', ['parent_id' => $cairo->id, 'ids' => [$giza->id]])
            ->assertUnprocessable()->assertJsonPath('code', 'validation.failed');
        $this->assertSame(0, $cairo->fresh()->position);
    }

    public function test_t_c_e2_07_01_arabic_name_is_required(): void
    {
        $this->manager()->postJson('/api/v1/admin/locations', ['name' => ['en' => 'Cairo']])
            ->assertUnprocessable()->assertJsonPath('code', 'validation.arabic_required');
        $this->assertDatabaseCount('locations', 0);
    }

    public function test_t_c_e2_07_02_area_parent_must_be_a_governorate(): void
    {
        $area = $this->area($this->governorate());

        $this->manager()->postJson('/api/v1/admin/locations', ['name' => ['ar' => 'حي'], 'parent_id' => $area->id])
            ->assertUnprocessable()->assertJsonPath('code', 'locations.invalid_parent');
        $this->assertDatabaseCount('locations', 2);
    }

    public function test_t_c_e2_07_03_used_or_parent_location_cannot_be_removed(): void
    {
        $governorate = $this->governorate();
        $usedArea = $this->area($governorate);
        $freeArea = $this->area($governorate, 'المعادي', 'Maadi', 1);
        User::factory()->create(['area_id' => $usedArea->id]);
        $admin = $this->manager();

        $admin->deleteJson("/api/v1/admin/locations/{$governorate->id}")->assertConflict()->assertJsonPath('code', 'locations.in_use');
        $admin->deleteJson("/api/v1/admin/locations/{$usedArea->id}")->assertConflict()->assertJsonPath('code', 'locations.in_use');
        $this->assertDatabaseCount('locations', 3);

        $admin->deleteJson("/api/v1/admin/locations/{$freeArea->id}")->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.location_removed'));
        $this->assertDatabaseMissing('locations', ['id' => $freeArea->id]);
    }

    public function test_a_user_choosing_the_area_during_removal_still_gets_in_use(): void
    {
        $area = $this->area($this->governorate());
        User::factory()->create(['area_id' => $area->id]);
        $this->app->bind(LocationUsage::class, fn () => new class implements LocationUsage
        {
            public function isUsed(Location $location): bool
            {
                return false;
            }
        });

        $this->manager()->deleteJson("/api/v1/admin/locations/{$area->id}")->assertConflict()->assertJsonPath('code', 'locations.in_use');
        $this->assertDatabaseHas('locations', ['id' => $area->id]);
    }

    public function test_location_usage_asks_the_user_adapter_and_the_ad_adapter(): void
    {
        $adapters = array_map(fn (LocationUsage $adapter): string => $adapter::class, iterator_to_array(app()->tagged('location.usage'), false));
        sort($adapters);

        $this->assertSame([AdLocationUsage::class, UserLocationUsage::class], $adapters);

        $usedByUser = $this->area($this->governorate());
        $usedByAd = $this->area($this->governorate('الجيزة', 'Giza', 1), 'الدقي', 'Dokki');
        $unused = $this->area($this->governorate('الأقصر', 'Luxor', 2), 'الكرنك', 'Karnak');
        User::factory()->create(['area_id' => $usedByUser->id]);
        Ad::factory()->live()->create(['area_id' => $usedByAd->id]);
        $usage = app(LocationUsage::class);

        $this->assertTrue($usage->isUsed($usedByUser), 'the user adapter is asked');
        $this->assertTrue($usage->isUsed($usedByAd), 'the ad adapter is asked');
        $this->assertFalse($usage->isUsed($unused));
    }

    public function test_t_c_e2_07_04_hidden_locations_leave_the_public_tree(): void
    {
        $cairo = $this->governorate();
        $visibleArea = $this->area($cairo);
        $hiddenArea = $this->area($cairo, 'المعادي', 'Maadi', 1);
        $giza = $this->governorate('الجيزة', 'Giza', 1);
        $this->area($giza, 'الدقي', null);
        $admin = $this->manager();

        $admin->postJson("/api/v1/admin/locations/{$hiddenArea->id}/hide")->assertOk()->assertJsonPath('data.is_hidden', true);
        $admin->postJson("/api/v1/admin/locations/{$giza->id}/hide")->assertOk();

        $this->withHeader('Accept-Language', 'ar')->getJson('/api/v1/locations')->assertOk()
            ->assertJsonPath('data', [['id' => $cairo->id, 'name' => 'القاهرة', 'areas' => [['id' => $visibleArea->id, 'name' => 'مدينة نصر']]]]);
        $this->withHeader('Accept-Language', 'en')->getJson('/api/v1/locations')->assertJsonPath('data.0.name', 'Cairo')->assertJsonCount(1, 'data');
        $admin->getJson('/api/v1/admin/locations')->assertJsonCount(2, 'data')->assertJsonPath('data.1.is_hidden', true);

        $admin->postJson("/api/v1/admin/locations/{$giza->id}/show")->assertOk()->assertJsonPath('data.is_hidden', false);
        $this->withHeader('Accept-Language', 'en')->getJson('/api/v1/locations')->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.areas.0.name', 'الدقي');
    }

    public function test_the_cached_tree_is_cleared_after_every_write(): void
    {
        $admin = $this->manager();
        $cairo = $this->governorate();

        $admin->getJson('/api/v1/admin/locations')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/locations')->assertJsonCount(1, 'data');

        $admin->postJson('/api/v1/admin/locations', ['name' => ['ar' => 'الجيزة']])->assertCreated();
        $this->getJson('/api/v1/locations')->assertJsonCount(2, 'data');

        $admin->patchJson("/api/v1/admin/locations/{$cairo->id}", ['name' => ['ar' => 'القاهرة الكبرى']])->assertOk();
        $this->getJson('/api/v1/locations')->assertJsonPath('data.0.name', 'القاهرة الكبرى');
        $admin->getJson('/api/v1/admin/locations')->assertJsonPath('data.0.name.en', null);

        $admin->postJson("/api/v1/admin/locations/{$cairo->id}/hide")->assertOk();
        $this->getJson('/api/v1/locations')->assertJsonCount(1, 'data');

        $admin->deleteJson("/api/v1/admin/locations/{$cairo->id}")->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.location_removed'));
        $admin->getJson('/api/v1/admin/locations')->assertJsonCount(1, 'data');
    }

    public function test_t_c_e2_07_08_location_writes_are_audited_and_need_locations_manage(): void
    {
        $admin = $this->manager();
        $id = $admin->postJson('/api/v1/admin/locations', ['name' => ['ar' => 'القاهرة']])->json('data.id');
        $otherId = $admin->postJson('/api/v1/admin/locations', ['name' => ['ar' => 'الجيزة']])->json('data.id');
        $admin->patchJson("/api/v1/admin/locations/$id", ['name' => ['ar' => 'القاهرة الكبرى']]);
        $admin->postJson("/api/v1/admin/locations/$id/hide");
        $admin->postJson("/api/v1/admin/locations/$id/show");
        $admin->putJson('/api/v1/admin/locations/reorder', ['parent_id' => null, 'ids' => [$otherId, $id]]);
        $admin->deleteJson("/api/v1/admin/locations/$id");

        $events = AuditEntry::orderBy('id')->pluck('event')->filter(fn ($event) => str_starts_with((string) $event, 'location.'))->values()->all();
        $this->assertSame(['location.created', 'location.created', 'location.updated', 'location.hidden', 'location.shown', 'location.reordered', 'location.removed'], $events);

        $updated = AuditEntry::where('event', 'location.updated')->firstOrFail();
        $this->assertSame('القاهرة', $updated->properties['old']['الاسم']['ar']);
        $this->assertSame('القاهرة الكبرى', $updated->properties['new']['الاسم']['ar']);
        $this->assertNotNull($updated->actor_id);

        $other = $this->actingAsAdminWith(['settings.view']);
        $other->getJson('/api/v1/admin/locations')->assertForbidden();
        $other->postJson('/api/v1/admin/locations', ['name' => ['ar' => 'س']])->assertForbidden();
        $other->patchJson("/api/v1/admin/locations/$otherId", ['name' => ['ar' => 'س']])->assertForbidden();
        $other->putJson('/api/v1/admin/locations/reorder', ['parent_id' => null, 'ids' => [$otherId]])->assertForbidden();
        $other->postJson("/api/v1/admin/locations/$otherId/hide")->assertForbidden();
        $other->postJson("/api/v1/admin/locations/$otherId/show")->assertForbidden();
        $other->deleteJson("/api/v1/admin/locations/$otherId")->assertForbidden();
        $this->assertDatabaseHas('locations', ['id' => $otherId]);
        $this->assertSame(7, AuditEntry::where('event', 'like', 'location.%')->count());
    }

    public function test_t_c_e2_07_08_locations_need_a_signed_in_admin(): void
    {
        $this->getJson('/api/v1/admin/locations')->assertUnauthorized();
        $this->postJson('/api/v1/admin/locations', ['name' => ['ar' => 'س']])->assertUnauthorized();
    }

    public function test_the_locations_manage_permission_has_an_arabic_label(): void
    {
        $this->assertDatabaseHas('permissions', ['name' => 'locations.manage', 'guard_name' => 'admin']);
        $this->assertSame('إدارة المواقع', trans('authorization::permissions.locations.manage', [], 'ar'));
    }
}
