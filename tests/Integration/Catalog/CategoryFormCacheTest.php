<?php

namespace Tests\Integration\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Catalog\Services\CategoryFieldService;
use Modules\Catalog\Services\CategoryFormService;
use Modules\Catalog\Services\CategoryService;
use Modules\Catalog\Services\CategoryTree;
use Tests\TestCase;

class CategoryFormCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CategoryTree::class)->forget();
    }

    public function test_the_form_is_read_from_the_cache_and_forget_clears_both_keys(): void
    {
        $main = Category::factory()->create();
        $leaf = Category::factory()->childOf($main)->create();
        CategoryField::factory()->create(['category_id' => $main->id]);
        $forms = app(CategoryFormService::class);
        $forms->form($leaf, 'ar');

        DB::enableQueryLog();
        $this->assertCount(1, $forms->form($leaf, 'ar')['fields']);
        // The failover cache may sit on the database store (CI), so cache table reads are not form queries.
        $this->assertSame([], array_values(array_filter(DB::getQueryLog(), fn (array $query): bool => ! str_contains($query['query'], '`cache`'))));

        app(CategoryTree::class)->forget();

        $this->assertFalse(Cache::store('failover')->has(CategoryTree::CACHE_KEY));
        $this->assertFalse(Cache::store('failover')->has(CategoryTree::FIELDS_CACHE_KEY));
    }

    public function test_a_field_write_shows_in_the_cached_form_of_a_child_at_once(): void
    {
        $main = Category::factory()->create();
        $leaf = Category::factory()->childOf($main)->create();
        $forms = app(CategoryFormService::class);
        $this->assertSame([], $forms->form($leaf, 'ar')['fields']);

        app(CategoryFieldService::class)->add(Admin::factory()->create(), $main, 'short_text', ['ar' => 'اسم'], [], false, false, []);

        $this->assertSame(['اسم'], array_column($forms->form($leaf, 'ar')['fields'], 'label'));
    }

    /**
     * @return list<string>
     */
    private function optionNames(Category $category): array
    {
        return array_column(app(CategoryFormService::class)->form($category, 'ar')['fields'][0]['options'], 'name');
    }

    public function test_option_writes_show_in_the_cached_child_form_after_each_write(): void
    {
        $main = Category::factory()->create();
        $leaf = Category::factory()->childOf($main)->create();
        $field = CategoryField::factory()->ofType('single_choice')->create(['category_id' => $main->id]);
        $a = CategoryFieldOption::factory()->create(['category_field_id' => $field->id, 'name' => ['ar' => 'أ'], 'position' => 0]);
        $b = CategoryFieldOption::factory()->create(['category_field_id' => $field->id, 'name' => ['ar' => 'ب'], 'position' => 1]);
        $admin = Admin::factory()->create();
        $service = app(CategoryFieldService::class);
        $this->assertSame(['أ', 'ب'], $this->optionNames($leaf));

        $service->addOption($admin, $field, ['ar' => 'ج']);
        $this->assertSame(['أ', 'ب', 'ج'], $this->optionNames($leaf));

        $service->renameOption($admin, $a, ['ar' => 'جديد']);
        $this->assertSame(['جديد', 'ب', 'ج'], $this->optionNames($leaf));

        $service->hideOption($admin, $b);
        $this->assertSame(['جديد', 'ج'], $this->optionNames($leaf));

        $service->showOption($admin, $b);
        $this->assertSame(['جديد', 'ب', 'ج'], $this->optionNames($leaf));

        $service->reorderOptions($admin, $field, [CategoryFieldOption::where('name->ar', 'ج')->value('id'), $b->id, $a->id]);
        $this->assertSame(['ج', 'ب', 'جديد'], $this->optionNames($leaf));
    }

    public function test_category_rename_hide_and_field_reorder_show_in_the_cached_form(): void
    {
        $main = Category::factory()->create();
        $leaf = Category::factory()->childOf($main)->create();
        $first = CategoryField::factory()->create(['category_id' => $leaf->id, 'label' => ['ar' => 'أول'], 'position' => 0]);
        $second = CategoryField::factory()->create(['category_id' => $leaf->id, 'label' => ['ar' => 'ثان'], 'position' => 1]);
        $admin = Admin::factory()->create();
        $forms = app(CategoryFormService::class);
        $this->assertSame(['أول', 'ثان'], array_column($forms->form($leaf, 'ar')['fields'], 'label'));
        $this->assertTrue($forms->form($leaf, 'ar')['category']['can_hold_ads']);

        app(CategoryService::class)->rename($admin, $leaf, ['ar' => 'اسم جديد', 'en' => 'New']);
        $this->assertSame('اسم جديد', $forms->form($leaf, 'ar')['category']['name']);

        app(CategoryService::class)->hide($admin, $leaf);
        $this->assertFalse($forms->form($leaf, 'ar')['category']['can_hold_ads']);

        app(CategoryFieldService::class)->reorder($admin, $leaf, [$second->id, $first->id]);
        $this->assertSame(['ثان', 'أول'], array_column($forms->form($leaf, 'ar')['fields'], 'label'));
    }

    public function test_an_option_list_and_is_required_change_reach_the_child_form(): void
    {
        $main = Category::factory()->create();
        $leaf = Category::factory()->childOf($main)->create();
        $field = CategoryField::factory()->ofType('single_choice')->create(['category_id' => $main->id, 'is_required' => false]);
        $forms = app(CategoryFormService::class);
        $this->assertFalse($forms->form($leaf, 'ar')['fields'][0]['is_required']);
        $admin = Admin::factory()->create();

        app(CategoryFieldService::class)->update($admin, $field, ['is_required' => true]);
        app(CategoryFieldService::class)->addOption($admin, $field, ['ar' => 'خيار']);

        $row = $forms->form($leaf, 'ar')['fields'][0];
        $this->assertTrue($row['is_required']);
        $this->assertSame(['خيار'], array_column($row['options'], 'name'));
    }

    public function test_a_category_written_outside_the_services_after_caching_still_gets_its_form(): void
    {
        $main = Category::factory()->create();
        CategoryField::factory()->create(['category_id' => $main->id, 'label' => ['ar' => 'رئيسي']]);
        $forms = app(CategoryFormService::class);
        $forms->form($main, 'ar');

        $late = Category::factory()->childOf($main)->create();
        CategoryField::factory()->create(['category_id' => $late->id, 'label' => ['ar' => 'متأخر']]);

        $this->assertSame(['رئيسي', 'متأخر'], array_column($forms->form($late, 'ar')['fields'], 'label'));
        $this->assertSame(['رئيسي', 'متأخر'], array_map(fn (array $field) => $field['label']['ar'], $forms->adminFields($late)));
    }
}
