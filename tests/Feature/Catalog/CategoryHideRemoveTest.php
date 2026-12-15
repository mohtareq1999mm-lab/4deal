<?php

namespace Tests\Feature\Catalog;

use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Contracts\CategoryUsage;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryPostingRules;
use Modules\Catalog\Services\CategoryTree;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CategoryHideRemoveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        $this->artisan('permissions:sync')->assertSuccessful();
        app(CategoryTree::class)->forget();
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
        return $this->actingAsAdminWith(['categories.manage']);
    }

    private function fakeUsage(int ...$idsWithAds): void
    {
        $this->app->instance(CategoryUsage::class, new class($idsWithAds) implements CategoryUsage
        {
            /** @param list<int> $ids */
            public function __construct(private array $ids) {}

            public function hasAds(Category $category): bool
            {
                return in_array($category->id, $this->ids, true);
            }
        });
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<int>
     */
    private function ids(array $nodes): array
    {
        return collect($nodes)->flatMap(fn (array $node): array => [$node['id'], ...$this->ids($node['children'])])->all();
    }

    public function test_t_c_e2_01_07_hidden_category_and_its_subtree_leave_the_public_tree(): void
    {
        $main = Category::factory()->create();
        $sub = Category::factory()->childOf($main)->create();
        $leaf = Category::factory()->childOf($sub)->create();
        $other = Category::factory()->create();
        $admin = $this->manager();

        $admin->postJson("/api/v1/admin/categories/{$sub->id}/hide")->assertOk()->assertJsonPath('data.is_hidden', true);

        $this->assertEqualsCanonicalizing([$main->id, $other->id], $this->ids($this->getJson('/api/v1/categories')->json('data')));

        $admin->postJson("/api/v1/admin/categories/{$sub->id}/show")->assertOk()->assertJsonPath('data.is_hidden', false);

        $this->assertContains($leaf->id, $this->ids($this->getJson('/api/v1/categories')->json('data')));
    }

    public function test_t_c_e2_01_16_hiding_a_category_with_descendants_hides_the_whole_subtree(): void
    {
        $main = Category::factory()->create();
        $sub = Category::factory()->childOf($main)->create();
        $leaf = Category::factory()->childOf($sub)->create();

        $this->manager()->postJson("/api/v1/admin/categories/{$main->id}/hide")->assertOk();

        $this->assertNull($sub->fresh()->hidden_at);
        $this->assertNull($leaf->fresh()->hidden_at);
        $admin = $this->manager();
        $nodes = collect($admin->getJson('/api/v1/admin/categories')->json('data.0.children.0'));
        $this->assertFalse($nodes['is_hidden']);
        $this->assertTrue($nodes['is_hidden_by_parent']);
        $this->assertTrue($nodes['children'][0]['is_hidden_by_parent']);
        $this->assertFalse($nodes['children'][0]['can_hold_ads']);
        $this->assertSame([], $this->getJson('/api/v1/categories')->json('data'));
    }

    public function test_t_c_e2_01_09_category_with_ads_can_be_hidden_but_not_removed(): void
    {
        $withAds = Category::factory()->childOf(Category::factory()->create())->create();
        $this->fakeUsage($withAds->id);
        $admin = $this->manager();

        $admin->postJson("/api/v1/admin/categories/{$withAds->id}/hide")->assertOk();
        $admin->deleteJson("/api/v1/admin/categories/{$withAds->id}")->assertStatus(409)->assertJsonPath('code', 'catalog.category_has_ads');

        $this->assertNotNull(Category::find($withAds->id));
        $this->assertSame(0, AuditEntry::where('event', 'category.removed')->count());
    }

    public function test_t_c_e2_01_10_category_with_children_cannot_be_removed(): void
    {
        $main = Category::factory()->create();
        Category::factory()->childOf($main)->create();

        $this->manager()->deleteJson("/api/v1/admin/categories/{$main->id}")
            ->assertStatus(409)->assertJsonPath('code', 'catalog.category_has_children');

        $this->assertNotNull(Category::find($main->id));
    }

    public function test_remove_deletes_the_row_and_image_clears_the_cache_and_is_audited(): void
    {
        Storage::disk('media')->put('categories/gone.jpg', 'x');
        $category = Category::factory()->create(['image_path' => 'categories/gone.jpg']);
        app(CategoryTree::class)->all();
        $admin = $this->manager();

        $admin->deleteJson("/api/v1/admin/categories/{$category->id}")->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.category_removed'));

        $this->assertNull(Category::find($category->id));
        Storage::disk('media')->assertMissing('categories/gone.jpg');
        $this->assertSame([], $admin->getJson('/api/v1/admin/categories')->json('data'));
        $this->assertSame(1, AuditEntry::where('event', 'category.removed')->count());
    }

    public function test_a_failed_image_delete_is_reported_and_the_remove_still_succeeds(): void
    {
        $category = Category::factory()->create();
        Storage::shouldReceive('disk')->with('media')->andReturn($disk = Mockery::mock());
        $disk->shouldReceive('delete')->andThrow(new \RuntimeException('disk down'));
        $disk->shouldReceive('url')->andReturn('u');

        $this->manager()->deleteJson("/api/v1/admin/categories/{$category->id}")->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.category_removed'));

        $this->assertNull(Category::find($category->id));
    }

    public function test_hide_and_show_are_audited_once_and_do_nothing_when_already_in_that_state(): void
    {
        $category = Category::factory()->create();
        $admin = $this->manager();

        $admin->postJson("/api/v1/admin/categories/{$category->id}/hide")->assertOk();
        $admin->postJson("/api/v1/admin/categories/{$category->id}/hide")->assertOk();
        $admin->postJson("/api/v1/admin/categories/{$category->id}/show")->assertOk();

        $this->assertSame(1, AuditEntry::where('event', 'category.hidden')->count());
        $this->assertSame(1, AuditEntry::where('event', 'category.shown')->count());
    }

    public function test_hide_show_and_remove_need_categories_manage(): void
    {
        $category = Category::factory()->create();
        $guest = $this->actingAsAdminWith([]);

        $guest->postJson("/api/v1/admin/categories/{$category->id}/hide")->assertForbidden();
        $guest->postJson("/api/v1/admin/categories/{$category->id}/show")->assertForbidden();
        $guest->deleteJson("/api/v1/admin/categories/{$category->id}")->assertForbidden();
        $this->assertNull($category->fresh()->hidden_at);
    }

    public function test_t_c_e2_01_12_only_leaf_subcategories_can_hold_ads(): void
    {
        $emptyMain = Category::factory()->create();
        $main = Category::factory()->create();
        $sub = Category::factory()->childOf($main)->create();
        $leaf = Category::factory()->childOf($sub)->create();

        $flags = [];

        foreach ($this->manager()->getJson('/api/v1/admin/categories')->json('data') as $node) {
            $flags += $this->flags($node);
        }

        $this->assertFalse($flags[$emptyMain->id]);
        $this->assertFalse($flags[$main->id]);
        $this->assertFalse($flags[$sub->id]);
        $this->assertTrue($flags[$leaf->id]);

        $rules = app(CategoryPostingRules::class);
        $this->assertSame($leaf->id, $rules->assertCanReceiveNewAd($leaf->id)->id);

        foreach ([$emptyMain, $main, $sub] as $category) {
            $this->assertNotPostable(fn () => $rules->assertCanReceiveNewAd($category->id));
            $this->assertNotPostable(fn () => $rules->assertCanKeepAd($category->id));
        }
    }

    public function test_t_c_e2_01_17_hiding_writes_nothing_to_ads(): void
    {
        $leaf = Category::factory()->childOf(Category::factory()->create())->create();
        $adStore = new class
        {
            public int $calls = 0;
        };
        $this->app->instance(CategoryUsage::class, new class($adStore) implements CategoryUsage
        {
            public function __construct(private object $adStore) {}

            public function hasAds(Category $category): bool
            {
                $this->adStore->calls++;

                return true;
            }
        });

        $this->manager()->postJson("/api/v1/admin/categories/{$leaf->id}/hide")->assertOk();
        $this->manager()->postJson("/api/v1/admin/categories/{$leaf->id}/show")->assertOk();

        $this->assertSame(0, $adStore->calls);
    }

    public function test_t_c_e2_01_18_hidden_leaf_refuses_new_ads_but_keeps_existing_ones(): void
    {
        $main = Category::factory()->create();
        $hiddenLeaf = Category::factory()->childOf($main)->hidden()->create();
        $underHidden = Category::factory()->childOf(Category::factory()->childOf(Category::factory()->hidden()->create())->create())->create();
        $rules = app(CategoryPostingRules::class);

        $this->assertNotPostable(fn () => $rules->assertCanReceiveNewAd($hiddenLeaf->id));
        $this->assertNotPostable(fn () => $rules->assertCanReceiveNewAd($underHidden->id));
        $rules->assertCanKeepAd($hiddenLeaf->id);
        $rules->assertCanKeepAd($underHidden->id);
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<int, bool>
     */
    private function flags(array $node): array
    {
        $flags = [$node['id'] => $node['can_hold_ads']];

        foreach ($node['children'] as $child) {
            $flags += $this->flags($child);
        }

        return $flags;
    }

    private function assertNotPostable(callable $check): void
    {
        try {
            $check();
            $this->fail('Expected catalog.category_not_postable.');
        } catch (ApiException $e) {
            $this->assertSame('catalog.category_not_postable', $e->errorCode->value);
        }
    }
}
