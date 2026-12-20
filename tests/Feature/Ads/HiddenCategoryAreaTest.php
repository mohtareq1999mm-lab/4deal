<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Epic 7 D14, D17: the hide warning (TC-E7-01-05) and the owner's own list of a hidden category's ad (TC-E7-07-05).
 */
class HiddenCategoryAreaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
        app(CategoryTree::class)->forget();
        app(LocationTree::class)->forget();
    }

    private function admin(): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions(['categories.manage', 'locations.manage']);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    public function test_t_c_e7_01_05_hiding_with_live_ads_needs_confirmation_and_reports_the_count(): void
    {
        $governorate = Location::factory()->create();
        $area = Location::factory()->areaOf($governorate)->create();
        $main = Category::factory()->create();
        $leaf = Category::factory()->childOf($main)->create();
        Ad::factory()->count(2)->live()->create(['category_id' => $leaf->id, 'area_id' => $area->id]);
        Ad::factory()->paused()->create(['category_id' => $leaf->id, 'area_id' => $area->id]);
        Ad::factory()->live()->create(['category_id' => $leaf->id, 'area_id' => $area->id, 'expires_at' => now()->subMinute()]);
        $admin = $this->admin();

        foreach ([["categories/{$main->id}", $main, 'catalog.hide_has_live_ads'], ["categories/{$leaf->id}", $leaf, 'catalog.hide_has_live_ads'], ["locations/{$governorate->id}", $governorate, 'locations.hide_has_live_ads'], ["locations/{$area->id}", $area, 'locations.hide_has_live_ads']] as [$path, $model, $code]) {
            $admin->postJson("/api/v1/admin/{$path}/hide")->assertStatus(409)->assertJsonPath('code', $code)->assertJsonPath('meta.live_ads_count', 2);
            $admin->postJson("/api/v1/admin/{$path}/hide", ['confirm' => false])->assertStatus(409)->assertJsonPath('code', $code);
            $this->assertNull($model->fresh()->hidden_at);
            $admin->postJson("/api/v1/admin/{$path}/hide", ['confirm' => true])->assertOk()->assertJsonPath('data.is_hidden', true);
            $this->assertNotNull($model->fresh()->hidden_at);
            $model->fresh()->update(['hidden_at' => null]);
        }

        $this->assertSame(4, AuditEntry::where('event', 'like', '%.hidden')->count());

        $empty = Category::factory()->childOf(Category::factory()->create())->create();
        $quiet = Location::factory()->create();
        $admin->postJson("/api/v1/admin/categories/{$empty->id}/hide")->assertOk();
        $admin->postJson("/api/v1/admin/locations/{$quiet->id}/hide")->assertOk();

        $admin->postJson("/api/v1/admin/categories/{$main->id}/hide", ['confirm' => 'maybe'])->assertStatus(422);
        $admin->postJson("/api/v1/admin/categories/{$main->id}/show")->assertOk();
    }

    public function test_t_c_e7_07_05_owner_still_sees_an_ad_in_a_hidden_category_in_their_list(): void
    {
        $owner = User::factory()->create(['status' => UserStatus::Active]);
        $category = Category::factory()->childOf(Category::factory()->hidden()->create())->create();
        $ad = Ad::factory()->live()->create(['user_id' => $owner->id, 'category_id' => $category->id]);
        $area = Location::factory()->areaOf(Location::factory()->hidden()->create())->create();
        $inHiddenArea = Ad::factory()->live()->create(['user_id' => $owner->id, 'area_id' => $area->id]);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($owner));

        $this->getJson('/api/v1/me/ads')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonFragment(['id' => $ad->id])->assertJsonFragment(['id' => $inHiddenArea->id]);
        $this->getJson("/api/v1/me/ads/{$ad->id}")->assertOk();
        $this->assertSame(AdStatus::Live, $ad->fresh()->status);
        $this->assertTrue($ad->fresh()->expires_at->isFuture());
    }
}
