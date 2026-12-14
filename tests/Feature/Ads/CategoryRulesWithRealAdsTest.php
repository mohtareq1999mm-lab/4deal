<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E2-01-33: the Epic 2 rules (D5 leaf rule, move, remove) hold against real ads, with no CategoryUsage fake.
 */
class CategoryRulesWithRealAdsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        $this->artisan('permissions:sync')->assertSuccessful();
        app(CategoryTree::class)->forget();
    }

    private function manager(): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions(['categories.manage']);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    public function test_t_c_e2_01_33_leaf_and_move_rules_hold_with_real_ads(): void
    {
        $main = Category::factory()->create();
        $withAds = Category::factory()->childOf($main)->create();
        $mover = Category::factory()->childOf($main)->create();
        $ad = Ad::factory()->pending()->create(['category_id' => $withAds->id]);

        $this->manager()->postJson('/api/v1/admin/categories', ['name' => ['ar' => 'فرع'], 'image' => UploadedFile::fake()->image('c.jpg', 40, 40), 'parent_id' => $withAds->id])
            ->assertStatus(409)->assertJsonPath('code', 'catalog.category_has_ads');
        $this->manager()->postJson("/api/v1/admin/categories/{$mover->id}/move", ['parent_id' => $withAds->id])
            ->assertStatus(409)->assertJsonPath('code', 'catalog.category_has_ads');
        $this->manager()->deleteJson("/api/v1/admin/categories/{$withAds->id}")
            ->assertStatus(409)->assertJsonPath('code', 'catalog.category_has_ads');
        $this->assertSame(0, Category::where('parent_id', $withAds->id)->count());

        $ad->delete();

        $this->manager()->postJson("/api/v1/admin/categories/{$mover->id}/move", ['parent_id' => $withAds->id])->assertOk();
    }
}
