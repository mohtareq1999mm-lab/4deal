<?php

namespace Tests\Feature\Search;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use Modules\Locations\Services\LocationTree;
use Modules\Subscriptions\Models\Subscription;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\Support\UsesSearchEngine;
use Tests\TestCase;

/**
 * Epic 8, E8-02 the Admin's control of the category-top queue: view, pin, unpin and reorder, audited. Runs against the
 * real Meilisearch.
 */
class QueueControlTest extends TestCase
{
    use RefreshDatabase, UsesSearchEngine;

    private int $place = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
        $this->bootSearchEngine();
        app(LocationTree::class)->forget();
        app(CategoryTree::class)->forget();
    }

    protected function tearDown(): void
    {
        $this->tearDownSearchEngine();

        parent::tearDown();
    }

    private function leaf(): Category
    {
        app(CategoryTree::class)->forget();

        return Category::factory()->childOf(Category::factory()->create())->create();
    }

    private function paidAd(Category $leaf): Ad
    {
        $subscription = Subscription::factory()->active()->create(['top_of_category' => true]);

        return Ad::factory()->inSubscription($subscription, ++$this->place)->live()
            ->create(['category_id' => $leaf->id, 'published_at' => now()->subDays(20 - $this->place)]);
    }

    private function admin(string ...$permissions): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser(Admin::factory()->create()->assignRole($role)));
    }

    private function manager(): static
    {
        return $this->admin('placements.manage');
    }

    private function url(Category $leaf, string $path = ''): string
    {
        return "/api/v1/admin/placements/categories/{$leaf->id}/queue{$path}";
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<int>
     */
    private function ids(array $query): array
    {
        $this->waitForSearch();

        return $this->withToken('')->getJson('/api/v1/ads?'.http_build_query($query))->assertOk()->json('data.*.id') ?? [];
    }

    private function turnEndsAt(Category $leaf): Carbon
    {
        return Carbon::parse(DB::table('category_queues')->where('category_id', $leaf->id)->value('turn_ends_at'));
    }

    public function test_t_c_e8_02_01_admin_sees_pinned_then_queue_order_with_turn_hours(): void
    {
        $leaf = $this->leaf();
        [$a, $b, $c] = [$this->paidAd($leaf), $this->paidAd($leaf), $this->paidAd($leaf)];
        $this->manager()->putJson($this->url($leaf, "/pins/{$a->id}"))->assertOk();

        $response = $this->manager()->getJson($this->url($leaf))->assertOk();

        $response->assertJsonPath('data.pinned.*.id', [$a->id])
            ->assertJsonPath('data.queue.*.id', [$c->id, $b->id])
            ->assertJsonPath('data.turn_hours', 24)
            ->assertJsonPath('data.turn_hours_setting', 'top_of_category_hours');
        $this->assertNotNull($response->json('data.turn_started_at'));
        $this->assertNotNull($response->json('data.turn_ends_at'));
    }

    public function test_t_c_e8_02_02_queue_screen_needs_placements_manage(): void
    {
        $leaf = $this->leaf();
        $ad = $this->paidAd($leaf);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken('')->getJson($this->url($leaf))->assertUnauthorized();
        $this->admin('ads.review')->getJson($this->url($leaf))->assertForbidden();
        $this->admin('ads.review')->putJson($this->url($leaf, "/pins/{$ad->id}"))->assertForbidden();
        $this->admin('ads.review')->deleteJson($this->url($leaf, "/pins/{$ad->id}"))->assertForbidden();
        $this->admin('ads.review')->putJson($this->url($leaf, '/order'), ['pinned' => [], 'queue' => [$ad->id]])->assertForbidden();
        $this->manager()->getJson($this->url($leaf))->assertOk();
    }

    public function test_t_c_e8_02_03_pinned_ad_stays_first_through_a_rotation(): void
    {
        $leaf = $this->leaf();
        [$a, $b, $c] = [$this->paidAd($leaf), $this->paidAd($leaf), $this->paidAd($leaf)];
        $this->manager()->putJson($this->url($leaf, "/pins/{$a->id}"))->assertOk();
        $this->assertSame([$a->id, $c->id, $b->id], $this->ids(['category' => $leaf->id, 'sort' => 'category']));

        $this->travel(25)->hours();
        $this->artisan('ads:rotate-queues')->assertSuccessful();

        $this->assertSame([$a->id, $b->id, $c->id], $this->ids(['category' => $leaf->id, 'sort' => 'category']), 'the pin skips the rotation, the first rotating ad goes to the end');
        $this->manager()->putJson($this->url($leaf, "/pins/{$b->id}"))->assertOk();
        $this->assertSame([$a->id, $b->id, $c->id], $this->ids(['category' => $leaf->id]));
        $this->manager()->deleteJson($this->url($leaf, "/pins/{$a->id}"))->assertOk();
        $this->assertSame([$b->id, $a->id, $c->id], $this->ids(['category' => $leaf->id]), 'the unpinned ad returns to its place in the rotation');
    }

    public function test_t_c_e8_02_04_ad_outside_the_queue_cannot_be_pinned(): void
    {
        $leaf = $this->leaf();
        $this->paidAd($leaf);
        $free = Ad::factory()->live()->create(['category_id' => $leaf->id]);
        $other = $this->paidAd($this->leaf());

        $this->manager()->putJson($this->url($leaf, "/pins/{$free->id}"))->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->manager()->putJson($this->url($leaf, "/pins/{$other->id}"))->assertStatus(409);
        $this->manager()->putJson($this->url($leaf, '/pins/999999'))->assertNotFound();
        $this->assertNull($free->fresh()->queue_pin_position);
        $this->assertNull($other->fresh()->queue_pin_position);
    }

    public function test_t_c_e8_02_05_reorder_does_not_restart_the_current_turn(): void
    {
        $leaf = $this->leaf();
        [$a, $b, $c, $d] = [$this->paidAd($leaf), $this->paidAd($leaf), $this->paidAd($leaf), $this->paidAd($leaf)];
        $this->manager()->putJson($this->url($leaf, "/pins/{$a->id}"))->assertOk();
        $this->manager()->putJson($this->url($leaf, "/pins/{$b->id}"))->assertOk();
        $this->travel(3)->hours();
        $endsAt = $this->turnEndsAt($leaf);

        $this->manager()->putJson($this->url($leaf, '/order'), ['pinned' => [$b->id, $a->id], 'queue' => [$c->id, $d->id]])
            ->assertOk()
            ->assertJsonPath('data.pinned.*.id', [$b->id, $a->id])
            ->assertJsonPath('data.queue.*.id', [$c->id, $d->id]);

        $this->assertTrue($endsAt->equalTo($this->turnEndsAt($leaf)), 'the turn end is unchanged');
        $this->assertSame([$b->id, $a->id, $c->id, $d->id], $this->ids(['category' => $leaf->id, 'sort' => 'category']));
        $this->manager()->putJson($this->url($leaf, '/order'), ['pinned' => [$b->id], 'queue' => [$c->id, $d->id]])->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->manager()->putJson($this->url($leaf, '/order'), ['pinned' => [$b->id, $a->id]])->assertStatus(422);
        $this->assertTrue($endsAt->equalTo($this->turnEndsAt($leaf)));
    }

    public function test_t_c_e8_02_06_pin_is_removed_when_the_ad_leaves_the_queue(): void
    {
        $leaf = $this->leaf();
        [$a, $b] = [$this->paidAd($leaf), $this->paidAd($leaf)];
        $this->manager()->putJson($this->url($leaf, "/pins/{$b->id}"))->assertOk();

        $b->update(['status' => AdStatus::Paused]);

        $this->assertNull($b->fresh()->queue_pin_position);
        $this->assertSame([$a->id], $this->ids(['category' => $leaf->id]));
        $b->update(['status' => AdStatus::Live]);
        $this->assertNull($b->fresh()->queue_pin_position, 'the ad returns unpinned');
        $this->assertSame([$a->id, $b->id], $this->ids(['category' => $leaf->id]));
    }

    public function test_t_c_e8_02_07_pin_unpin_and_reorder_are_audited(): void
    {
        $leaf = $this->leaf();
        [$a, $b, $c] = [$this->paidAd($leaf), $this->paidAd($leaf), $this->paidAd($leaf)];

        $this->manager()->putJson($this->url($leaf, "/pins/{$a->id}"))->assertOk();
        $this->manager()->putJson($this->url($leaf, "/pins/{$b->id}"))->assertOk();
        $this->manager()->putJson($this->url($leaf, '/order'), ['pinned' => [$b->id, $a->id], 'queue' => [$c->id]])->assertOk();
        $this->manager()->deleteJson($this->url($leaf, "/pins/{$a->id}"))->assertOk();

        $entry = fn (string $event) => AuditEntry::query()->where('event', $event)->orderBy('id')->get();
        $this->assertCount(2, $entry('queue.pinned'));
        $this->assertCount(1, $entry('queue.reordered'));
        $this->assertCount(1, $entry('queue.unpinned'));
        $first = $entry('queue.pinned')[0]->properties;
        $this->assertSame([], $first['old']['الإعلانات المثبتة']);
        $this->assertSame([$a->id], $first['new']['الإعلانات المثبتة']);
        $this->assertSame([$c->id, $b->id, $a->id], $first['old']['ترتيب الدور']);
        $reordered = $entry('queue.reordered')[0];
        $this->assertSame([$a->id, $b->id], $reordered->properties['old']['الإعلانات المثبتة']);
        $this->assertSame([$b->id, $a->id], $reordered->properties['new']['الإعلانات المثبتة']);
        $this->assertSame([$b->id], $entry('queue.unpinned')[0]->properties['new']['الإعلانات المثبتة']);
        $this->assertNotNull($reordered->actor_id);
    }
}
