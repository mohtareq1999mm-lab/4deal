<?php

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Contracts\CategoryUsage;
use Modules\Catalog\Events\CategorySubtreeMoved;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Services\CategoryTree;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CategoryMoveTest extends TestCase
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

    private function move(Category $category, ?Category $target): TestResponse
    {
        return $this->manager()->postJson("/api/v1/admin/categories/{$category->id}/move", ['parent_id' => $target?->id]);
    }

    /**
     * @return array{Category, Category, Category, Category}
     */
    private function chain(): array
    {
        $main = Category::factory()->create();
        $sub = Category::factory()->childOf($main)->create();
        $child = Category::factory()->childOf($sub)->create();
        $grandchild = Category::factory()->childOf($child)->create();

        return [$main, $sub, $child, $grandchild];
    }

    public function test_t_c_e2_01_08_move_refuses_own_subtree_and_category_with_ads(): void
    {
        [, $sub, $child] = $this->chain();
        $other = Category::factory()->create();
        $withAds = Category::factory()->childOf($other)->create();
        $this->fakeUsage($withAds->id);

        $this->move($sub, $sub)->assertStatus(422)->assertJsonPath('code', 'catalog.invalid_parent');
        $this->move($sub, $child)->assertStatus(422)->assertJsonPath('code', 'catalog.invalid_parent');
        $this->move($sub, $withAds)->assertStatus(409)->assertJsonPath('code', 'catalog.category_has_ads');

        $this->assertNotSame($withAds->id, $sub->fresh()->parent_id);
        $this->assertSame(0, AuditEntry::where('event', 'category.moved')->count());
    }

    public function test_t_c_e2_01_19_moving_a_subcategory_moves_three_levels_below_it(): void
    {
        [$main, $sub, $child, $grandchild] = $this->chain();
        $leaf = Category::factory()->childOf($grandchild)->create();
        $otherMain = Category::factory()->create();
        $admin = $this->manager();

        $admin->postJson("/api/v1/admin/categories/{$sub->id}/move", ['parent_id' => $otherMain->id])
            ->assertOk()->assertJsonPath('data.parent_id', $otherMain->id);

        $node = collect($admin->getJson('/api/v1/admin/categories')->json('data'))->firstWhere('id', $otherMain->id);
        $this->assertSame([$sub->id], collect($node['children'])->pluck('id')->all());
        $this->assertSame($leaf->id, $node['children'][0]['children'][0]['children'][0]['children'][0]['id']);
        $this->assertSame(5, $node['children'][0]['children'][0]['children'][0]['children'][0]['depth']);
        $this->assertSame([], collect($admin->getJson('/api/v1/admin/categories')->json('data'))->firstWhere('id', $main->id)['children']);
    }

    public function test_t_c_e2_01_20_descendant_links_are_unchanged_after_a_move(): void
    {
        [, $sub, $child, $grandchild] = $this->chain();
        $otherMain = Category::factory()->create();
        $before = Category::whereIn('id', [$child->id, $grandchild->id])->orderBy('id')->get(['id', 'parent_id', 'position', 'hidden_at'])->toArray();

        $this->move($sub, $otherMain)->assertOk();

        $this->assertSame($before, Category::whereIn('id', [$child->id, $grandchild->id])->orderBy('id')->get(['id', 'parent_id', 'position', 'hidden_at'])->toArray());
        $this->assertSame($sub->id, $child->fresh()->parent_id);
    }

    public function test_t_c_e2_01_21_circular_moves_are_refused(): void
    {
        [$main, $sub, $child, $grandchild] = $this->chain();

        foreach ([$main, $sub, $child, $grandchild] as $target) {
            $this->move($main, $target)->assertStatus(422)->assertJsonPath('code', 'catalog.invalid_parent');
        }

        $this->assertNull($main->fresh()->parent_id);
        $this->assertSame($child->id, $grandchild->fresh()->parent_id);
        $this->assertSame(0, AuditEntry::where('event', 'category.moved')->count());
    }

    public function test_t_c_e2_01_22_move_past_max_depth_counts_the_deepest_descendant(): void
    {
        config(['catalog.max_depth' => 4]);
        [$main, $sub, $child] = $this->chain();
        $deep = Category::factory()->create();
        $deepChild = Category::factory()->childOf($deep)->create();
        $deepGrandchild = Category::factory()->childOf($deepChild)->create();

        $this->move($sub, $deepGrandchild)->assertStatus(422)->assertJsonPath('code', 'catalog.max_depth_exceeded');
        $this->move($child, $deepChild)->assertOk();
        $this->move($sub, $deep)->assertOk();
        $this->assertSame($deep->id, $sub->fresh()->parent_id);
        $this->assertNull($main->fresh()->parent_id);

        $this->move($sub, $main)->assertOk();
        $this->move($sub, null)->assertOk();
        $this->assertNull($sub->fresh()->parent_id);
    }

    public function test_t_c_e2_01_22_depth_at_the_limit_is_allowed(): void
    {
        config(['catalog.max_depth' => 3]);
        [, $sub] = $this->chain();
        $otherMain = Category::factory()->create();

        $this->move($sub, $otherMain)->assertStatus(422)->assertJsonPath('code', 'catalog.max_depth_exceeded');
        $this->move($sub, null)->assertOk();
    }

    public function test_t_c_e2_01_23_category_with_ads_cannot_move_to_the_top(): void
    {
        $main = Category::factory()->create();
        $leaf = Category::factory()->childOf($main)->create();
        $this->fakeUsage($leaf->id);

        $this->move($leaf, null)->assertStatus(409)->assertJsonPath('code', 'catalog.category_has_ads');
        $this->assertSame($main->id, $leaf->fresh()->parent_id);

        $other = Category::factory()->create();
        $this->move($leaf, $other)->assertOk();
    }

    public function test_t_c_e2_01_24_move_with_a_label_clash_is_refused_with_the_labels(): void
    {
        Event::fake([CategorySubtreeMoved::class]);
        [$main, $sub, $child] = $this->chain();
        $target = Category::factory()->create();
        $targetChild = Category::factory()->childOf($target)->create();
        CategoryField::factory()->for($target)->create(['label' => ['ar' => 'المساحة']]);
        CategoryField::factory()->for($targetChild)->create(['label' => ['ar' => 'عدد الغرف']]);
        CategoryField::factory()->for($child)->create(['label' => ['ar' => 'المساحة']]);
        CategoryField::factory()->for($sub)->create(['label' => ['ar' => 'عدد الغرف']]);
        CategoryField::factory()->for($main)->create(['label' => ['ar' => 'اللون']]);

        $this->move($sub, $targetChild)->assertStatus(422)->assertJsonPath('code', 'catalog.label_taken')->assertJsonPath('errors.labels', ['المساحة', 'عدد الغرف']);
        $this->move($sub, $target)->assertStatus(422)->assertJsonPath('errors.labels', ['المساحة']);

        $this->assertSame($main->id, $sub->fresh()->parent_id);
        $this->assertSame(0, AuditEntry::where('event', 'category.moved')->count());
        Event::assertNotDispatched(CategorySubtreeMoved::class);

        CategoryField::where('category_id', $child->id)->first()->update(['hidden_at' => now()]);
        $this->move($sub, $target)->assertOk();
        $this->move($sub, null)->assertOk();
    }

    public function test_a_hidden_field_cannot_be_shown_after_a_move_made_its_label_clash(): void
    {
        [, $sub, $child] = $this->chain();
        $target = Category::factory()->create();
        CategoryField::factory()->for($target)->create(['label' => ['ar' => 'اللون']]);
        $hidden = CategoryField::factory()->for($child)->hidden()->create(['label' => ['ar' => 'اللون']]);

        $this->move($sub, $target)->assertOk();

        $this->manager()->postJson("/api/v1/admin/category-fields/{$hidden->id}/show")->assertStatus(422)->assertJsonPath('code', 'catalog.label_taken');
        $this->assertNotNull($hidden->fresh()->hidden_at);
    }

    public function test_t_c_e2_01_25_move_writes_one_audit_entry_clears_the_cache_and_dispatches_one_event(): void
    {
        Event::fake([CategorySubtreeMoved::class]);
        [$main, $sub, $child, $grandchild] = $this->chain();
        $otherMain = Category::factory()->create();
        $this->partialMock(CategoryTree::class, fn ($mock) => $mock->shouldReceive('forget')->once());

        $this->move($sub, $otherMain)->assertOk();

        $entries = AuditEntry::where('event', 'category.moved')->get();
        $this->assertCount(1, $entries);
        $this->assertSame($sub->id, (int) $entries[0]->subject_id);
        $this->assertSame($main->id, $entries[0]->properties['old']['القسم الأعلى']);
        $this->assertSame($otherMain->id, $entries[0]->properties['new']['القسم الأعلى']);
        $this->assertEqualsCanonicalizing([$sub->id, $child->id, $grandchild->id], $entries[0]->properties['new']['الأقسام المنقولة']);
        Event::assertDispatchedTimes(CategorySubtreeMoved::class, 1);
        Event::assertDispatched(CategorySubtreeMoved::class, fn (CategorySubtreeMoved $event): bool => $event->categoryId === $sub->id
            && $event->oldParentId === $main->id
            && $event->newParentId === $otherMain->id
            && count($event->subtreeIds) === 3);
    }

    public function test_a_refused_move_dispatches_no_event(): void
    {
        Event::fake([CategorySubtreeMoved::class]);
        [, $sub] = $this->chain();

        $this->move($sub, $sub)->assertStatus(422);

        Event::assertNotDispatched(CategorySubtreeMoved::class);
    }

    public function test_t_c_e2_01_26_moving_under_a_hidden_parent_hides_the_subtree(): void
    {
        [, $sub, $child] = $this->chain();
        $hidden = Category::factory()->hidden()->create();
        $admin = $this->manager();

        $admin->postJson("/api/v1/admin/categories/{$sub->id}/move", ['parent_id' => $hidden->id])->assertOk();

        $this->assertNull($sub->fresh()->hidden_at);
        $this->assertNull($child->fresh()->hidden_at);
        $node = collect($admin->getJson('/api/v1/admin/categories')->json('data'))->firstWhere('id', $hidden->id)['children'][0];
        $this->assertTrue($node['is_hidden_by_parent']);
        $this->assertTrue($node['children'][0]['is_hidden_by_parent']);
        $this->assertSame([], collect($this->getJson('/api/v1/categories')->json('data'))->pluck('id')->intersect([$hidden->id, $sub->id, $child->id])->all());
    }

    public function test_a_moved_category_goes_last_under_a_parent_that_has_children(): void
    {
        [, $sub, $child, $grandchild] = $this->chain();
        $target = Category::factory()->create();
        $first = Category::factory()->childOf($target)->create(['position' => 0]);
        $second = Category::factory()->childOf($target)->create(['position' => 1]);
        $childPosition = $child->position;

        $this->move($sub, $target)->assertOk();

        $positions = Category::where('parent_id', $target->id)->pluck('position', 'id');
        $this->assertSame(2, $positions[$sub->id]);
        $this->assertCount(3, $positions->unique());
        $this->assertSame([$first->id, $second->id, $sub->id], Category::where('parent_id', $target->id)->orderBy('position')->pluck('id')->all());
        $this->assertSame($childPosition, $child->fresh()->position);
        $this->assertSame($child->id, $grandchild->fresh()->parent_id);
    }

    public function test_moving_to_the_current_parent_changes_nothing(): void
    {
        Event::fake([CategorySubtreeMoved::class]);
        [$main, $sub] = $this->chain();
        $position = $sub->position;
        $this->partialMock(CategoryTree::class, fn ($mock) => $mock->shouldReceive('forget')->never());

        $this->move($sub, $main)->assertOk()->assertJsonPath('data.parent_id', $main->id);

        $this->assertSame($position, $sub->fresh()->position);
        $this->assertSame(0, AuditEntry::where('event', 'category.moved')->count());
        Event::assertNotDispatched(CategorySubtreeMoved::class);
    }

    public function test_move_needs_categories_manage_and_a_present_existing_parent(): void
    {
        [, $sub] = $this->chain();

        $this->actingAsAdminWith([])->postJson("/api/v1/admin/categories/{$sub->id}/move", ['parent_id' => null])->assertForbidden();
        $this->manager()->postJson("/api/v1/admin/categories/{$sub->id}/move", [])->assertStatus(422);
        $this->manager()->postJson("/api/v1/admin/categories/{$sub->id}/move", ['parent_id' => 99999])->assertStatus(422);
    }
}
