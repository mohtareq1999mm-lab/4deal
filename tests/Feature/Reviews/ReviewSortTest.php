<?php

namespace Tests\Feature\Reviews;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Catalog\Models\Category;
use Modules\Locations\Services\LocationTree;
use Modules\Reviews\Models\Review;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\Support\UsesSearchEngine;
use Tests\TestCase;

/**
 * TC-E9-03-05: the `good_reviews` sort on `GET /api/v1/ads` follows the moderation decisions (D9). Runs against the real Meilisearch.
 */
class ReviewSortTest extends TestCase
{
    use RefreshDatabase, UsesSearchEngine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootSearchEngine();
        app(LocationTree::class)->forget();
        $this->artisan('permissions:sync')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        $this->tearDownSearchEngine();

        parent::tearDown();
    }

    private function moderator(): static
    {
        $role = Role::firstOrCreate(['name' => 'مشرف تقييمات', 'guard_name' => 'admin']);
        $role->syncPermissions(['reviews.moderate']);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser(Admin::factory()->create()->assignRole($role)));
    }

    /**
     * @return list<int>
     */
    private function sorted(): array
    {
        $this->waitForSearch();
        $this->withoutToken();

        return $this->getJson('/api/v1/ads?sort=good_reviews')->assertOk()->json('data.*.id') ?? [];
    }

    public function test_t_c_e9_03_05_the_good_reviews_sort_follows_the_counts(): void
    {
        $leaf = Category::factory()->childOf(Category::factory()->create())->create();
        $newer = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subHour()]);
        $older = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subDays(2)]);
        $this->assertSame([$newer->id, $older->id], $this->sorted());

        $good = Review::factory()->create(['ad_id' => $older->id, 'ad_stars' => 5]);
        $this->assertSame([$newer->id, $older->id], $this->sorted(), 'A pending review does not count.');

        $this->moderator()->postJson("/api/v1/admin/reviews/{$good->id}/approve")->assertOk();
        $this->assertSame([$older->id, $newer->id], $this->sorted());

        $bad = Review::factory()->create(['ad_id' => $newer->id, 'ad_stars' => 2]);
        $this->moderator()->postJson("/api/v1/admin/reviews/{$bad->id}/approve")->assertOk();
        $this->assertSame([$older->id, $newer->id], $this->sorted(), 'Only 4 and 5 stars are good reviews.');
    }
}
