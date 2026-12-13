<?php

namespace Tests\Integration\Catalog;

use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Catalog\Services\CategoryFieldService;
use Modules\Catalog\Services\CategoryTree;
use RuntimeException;
use Tests\TestCase;

class CategoryFieldWritesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CategoryTree::class)->forget();
    }

    public function test_the_field_tables_have_the_planned_columns(): void
    {
        $this->assertSame(
            ['id', 'category_id', 'field_type_id', 'label', 'placeholder', 'is_required', 'is_filterable', 'is_system', 'position', 'settings', 'hidden_at', 'created_at', 'updated_at'],
            Schema::getColumnListing('category_fields'),
        );
        $this->assertSame(['id', 'category_field_id', 'name', 'position', 'hidden_at', 'created_at', 'updated_at'], Schema::getColumnListing('category_field_options'));
    }

    public function test_t_c_e2_03_06_the_label_rule_covers_ancestors_and_the_whole_subtree_but_not_hidden_or_system_fields(): void
    {
        $main = Category::factory()->create();
        $sub = Category::factory()->childOf($main)->create();
        $deep = Category::factory()->childOf($sub)->create();
        $service = app(CategoryFieldService::class);
        $admin = Admin::factory()->create();
        CategoryField::factory()->for($deep)->create(['label' => ['ar' => 'عميق']]);
        CategoryField::factory()->for($main)->hidden()->create(['label' => ['ar' => 'مخفي']]);
        CategoryField::factory()->for($main)->system()->create(['label' => ['ar' => 'الصور']]);

        $this->assertThrowsLabelTaken(fn () => $service->add($admin, $main, 'short_text', ['ar' => 'عميق'], [], false, false, []));
        $this->assertThrowsLabelTaken(fn () => $service->add($admin, $sub, 'short_text', ['ar' => 'عميق'], [], false, false, []));

        foreach (['مخفي', 'الصور'] as $label) {
            $this->assertSame($label, $service->add($admin, $deep, 'short_text', ['ar' => $label], [], false, false, [])->getTranslation('label', 'ar'));
        }
    }

    public function test_a_failed_audit_rolls_back_the_field_and_keeps_the_cache(): void
    {
        $category = Category::factory()->create();
        $this->app->instance(AuditLogger::class, new class extends AuditLogger
        {
            public function __construct() {}

            public function log(...$arguments): never
            {
                throw new RuntimeException('audit down');
            }
        });
        $this->partialMock(CategoryTree::class, fn ($mock) => $mock->shouldReceive('forget')->never());

        try {
            app(CategoryFieldService::class)->add(Admin::factory()->create(), $category, 'number', ['ar' => 'السعر'], [], false, true, []);
            $this->fail('The write should have failed.');
        } catch (RuntimeException) {
            $this->assertSame(0, CategoryField::count());
        }
    }

    public function test_a_field_write_clears_the_cached_tree(): void
    {
        Category::factory()->create();
        $tree = app(CategoryTree::class);
        $tree->all();
        $this->assertTrue(Cache::store('failover')->has(CategoryTree::CACHE_KEY));

        app(CategoryFieldService::class)->add(Admin::factory()->create(), Category::first(), 'short_text', ['ar' => 'اسم'], [], false, false, []);

        $this->assertFalse(Cache::store('failover')->has(CategoryTree::CACHE_KEY));
    }

    public function test_t_c_e2_06_06_field_and_option_changes_touch_no_value_rows(): void
    {
        Schema::create('fake_ad_values', function ($table) {
            $table->temporary();
            $table->id();
            $table->unsignedBigInteger('category_field_id');
            $table->string('value');
        });
        $field = CategoryField::factory()->ofType('single_choice')->create(['label' => ['ar' => 'قديم']]);
        $option = CategoryFieldOption::factory()->create(['category_field_id' => $field->id]);
        DB::table('fake_ad_values')->insert(['category_field_id' => $field->id, 'value' => 'x']);
        $service = app(CategoryFieldService::class);
        $admin = Admin::factory()->create();

        $service->update($admin, $field, ['label' => ['ar' => 'جديد']]);
        $service->hide($admin, $field);
        $service->hideOption($admin, $option);

        $this->assertSame([['category_field_id' => $field->id, 'value' => 'x']], DB::table('fake_ad_values')->get(['category_field_id', 'value'])->map(fn ($row) => (array) $row)->all());
        $this->assertSame(1, CategoryField::count());
        DB::statement('DROP TEMPORARY TABLE fake_ad_values');
    }

    public function test_deleting_a_category_removes_its_fields_and_options_by_cascade_only(): void
    {
        $field = CategoryField::factory()->ofType('single_choice')->create();
        CategoryFieldOption::factory()->create(['category_field_id' => $field->id]);

        Category::whereKey($field->category_id)->delete();

        $this->assertSame(0, CategoryField::count());
        $this->assertSame(0, CategoryFieldOption::count());
        $this->assertSame(0, AuditEntry::where('event', 'like', 'category_field%')->count());
    }

    private function assertThrowsLabelTaken(callable $call): void
    {
        try {
            $call();
            $this->fail('Expected catalog.label_taken.');
        } catch (ApiException $e) {
            $this->assertSame('catalog.label_taken', $e->errorCode->value);
        }
    }
}
