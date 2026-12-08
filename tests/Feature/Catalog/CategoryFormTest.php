<?php

namespace Tests\Feature\Catalog;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Modules\Admin\Models\Admin;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Catalog\Models\FieldType;
use Modules\Catalog\Services\CategoryTree;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Throwable;

class CategoryFormTest extends TestCase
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

    private function field(Category $category, string $label, int $position = 0, string $type = 'short_text'): CategoryField
    {
        return CategoryField::factory()->ofType($type)->create(['category_id' => $category->id, 'label' => ['ar' => $label, 'en' => $label.' en'], 'position' => $position]);
    }

    /**
     * @return list<string>
     */
    private function labels(Category $category): array
    {
        return array_column($this->withHeader('Accept-Language', 'ar')->getJson("/api/v1/categories/{$category->id}/form")->assertOk()->json('data.fields'), 'label');
    }

    /**
     * Main, middle and leaf categories, each with two fields saved out of order.
     *
     * @return array{Category, Category, Category}
     */
    private function chain(): array
    {
        $main = Category::factory()->create();
        $mid = Category::factory()->childOf($main)->create();
        $leaf = Category::factory()->childOf($mid)->create();
        $this->field($main, 'م٢', 1);
        $this->field($main, 'م١', 0);
        $this->field($mid, 'و٢', 1);
        $this->field($mid, 'و١', 0);
        $this->field($leaf, 'ف١', 0);

        return [$main, $mid, $leaf];
    }

    public function test_t_c_e2_05_01_form_lists_ancestor_fields_top_down_then_own(): void
    {
        [, , $leaf] = $this->chain();

        $response = $this->withHeader('Accept-Language', 'ar')->getJson("/api/v1/categories/{$leaf->id}/form")->assertOk();

        $this->assertSame(['م١', 'م٢', 'و١', 'و٢', 'ف١'], array_column($response->json('data.fields'), 'label'));
        $this->assertSame([true, true, true, true, false], array_column($response->json('data.fields'), 'inherited'));
        $response->assertJsonPath('data.category.id', $leaf->id)->assertJsonPath('data.category.can_hold_ads', true);
    }

    public function test_t_c_e2_05_02_a_parent_field_change_reaches_every_level_below(): void
    {
        [$main, $mid, $leaf] = $this->chain();
        $this->assertContains('م١', $this->labels($leaf));
        $field = CategoryField::where('category_id', $main->id)->orderBy('position')->first();

        $this->manager()->patchJson("/api/v1/admin/category-fields/{$field->id}", ['label' => ['ar' => 'جديد', 'en' => 'New']])->assertOk();

        foreach ([$mid, $leaf] as $category) {
            $labels = $this->labels($category);
            $this->assertContains('جديد', $labels);
            $this->assertNotContains('م١', $labels);
        }
        $this->assertSame(1, CategoryField::where('label->ar', 'جديد')->count());
    }

    public function test_t_c_e2_05_03_subcategory_can_add_but_not_hide_an_inherited_field(): void
    {
        [$main, $mid] = $this->chain();
        $inherited = CategoryField::where('category_id', $main->id)->orderBy('position')->first();

        $this->manager()->postJson("/api/v1/admin/categories/{$mid->id}/fields", ['field_type' => 'number', 'label' => ['ar' => 'السعر']])->assertCreated();
        $this->assertContains('السعر', $this->labels($mid));

        $list = $this->manager()->getJson("/api/v1/admin/categories/{$mid->id}/fields")->assertOk()->json('data');
        $row = collect($list)->firstWhere('id', $inherited->id);
        $this->assertSame(['id' => $main->id, 'name' => ['ar' => $main->getTranslation('name', 'ar'), 'en' => $main->getTranslation('name', 'en')]], $row['inherited_from']);
        $this->assertNull(collect($list)->firstWhere('label.ar', 'السعر')['inherited_from']);

        $this->assertNull($inherited->fresh()->hidden_at);
        $this->assertContains('م١', $this->labels($mid));
    }

    public function test_hiding_through_a_child_route_cannot_reach_the_parents_field(): void
    {
        [$main, $mid] = $this->chain();
        $parentField = CategoryField::where('category_id', $main->id)->first();
        $ownField = CategoryField::where('category_id', $mid->id)->first();

        $this->manager()->postJson("/api/v1/admin/category-fields/{$ownField->id}/hide")->assertOk();
        $this->manager()->postJson("/api/v1/admin/categories/{$mid->id}/fields/{$parentField->id}/hide")->assertNotFound();
        $this->manager()->putJson("/api/v1/admin/categories/{$mid->id}/fields/reorder", ['ids' => [$parentField->id]])->assertStatus(422);

        $this->assertNull($parentField->fresh()->hidden_at);
        $this->assertNotNull($ownField->fresh()->hidden_at);
        $this->assertContains('م١', $this->labels($mid));
    }

    public function test_t_c_e2_05_04_field_hidden_on_a_parent_leaves_every_child_form(): void
    {
        [$main, $mid, $leaf] = $this->chain();
        $field = CategoryField::where('category_id', $main->id)->orderBy('position')->first();
        $this->assertContains('م١', $this->labels($leaf));

        $this->manager()->postJson("/api/v1/admin/category-fields/{$field->id}/hide")->assertOk();

        foreach ([$main, $mid, $leaf] as $category) {
            $this->assertNotContains('م١', $this->labels($category));
        }
        $row = collect($this->manager()->getJson("/api/v1/admin/categories/{$leaf->id}/fields")->json('data'))->firstWhere('id', $field->id);
        $this->assertTrue($row['is_hidden']);
    }

    public function test_t_c_e2_05_05_moved_subtree_gets_the_new_ancestors_fields_at_every_level(): void
    {
        [, $mid, $leaf] = $this->chain();
        $other = Category::factory()->create();
        $this->field($other, 'آخر');
        $this->assertNotContains('آخر', $this->labels($leaf));

        $this->manager()->postJson("/api/v1/admin/categories/{$mid->id}/move", ['parent_id' => $other->id])->assertOk();

        $this->assertSame(['آخر', 'و١', 'و٢'], $this->labels($mid));
        $this->assertSame(['آخر', 'و١', 'و٢', 'ف١'], $this->labels($leaf));
    }

    public function test_t_c_e2_05_06_hidden_category_form_answers_with_can_hold_ads_false(): void
    {
        [, $mid, $leaf] = $this->chain();
        $this->manager()->postJson("/api/v1/admin/categories/{$mid->id}/hide")->assertOk();

        $this->withHeader('Accept-Language', 'ar')->getJson("/api/v1/categories/{$leaf->id}/form")->assertOk()
            ->assertJsonPath('data.category.can_hold_ads', false)
            ->assertJsonPath('data.fields.0.label', 'م١');
        $this->getJson("/api/v1/categories/{$mid->id}/form")->assertOk()->assertJsonPath('data.category.can_hold_ads', false);
        $this->getJson('/api/v1/categories/999999/form')->assertNotFound();
    }

    public function test_a_public_caller_reading_a_hidden_category_form_gets_the_minimal_shape(): void
    {
        $main = Category::factory()->create();
        $hidden = Category::factory()->childOf($main)->create(['name' => ['ar' => 'مخفي'], 'hidden_at' => now()]);
        app(CategoryTree::class)->forget();

        $this->getJson("/api/v1/categories/{$hidden->id}/form")->assertOk()
            ->assertJsonPath('data.category', ['id' => $hidden->id, 'name' => 'مخفي', 'can_hold_ads' => false])
            ->assertJsonPath('data.fields', []);
    }

    public function test_t_c_e2_05_08_fields_of_old_ancestors_leave_the_form_after_a_move(): void
    {
        [$main, $mid, $leaf] = $this->chain();
        $this->assertContains('م١', $this->labels($leaf));

        $this->manager()->postJson("/api/v1/admin/categories/{$mid->id}/move", ['parent_id' => null])->assertOk();

        $this->assertSame(['و١', 'و٢', 'ف١'], $this->labels($leaf));
        $this->assertSame(2, CategoryField::where('category_id', $main->id)->count());
    }

    public function test_the_form_gives_visible_options_and_texts_in_the_request_language_with_arabic_fallback(): void
    {
        $category = Category::factory()->create();
        $field = CategoryField::factory()->ofType('single_choice')->create([
            'category_id' => $category->id, 'label' => ['ar' => 'الغرف', 'en' => 'Rooms'], 'placeholder' => ['ar' => 'اختر'],
        ]);
        CategoryFieldOption::factory()->create(['category_field_id' => $field->id, 'name' => ['ar' => 'غرفة', 'en' => 'One'], 'position' => 0]);
        CategoryFieldOption::factory()->create(['category_field_id' => $field->id, 'name' => ['ar' => 'غرفتان'], 'position' => 1]);
        CategoryFieldOption::factory()->hidden()->create(['category_field_id' => $field->id, 'name' => ['ar' => 'مخفي'], 'position' => 2]);

        $en = $this->withHeader('Accept-Language', 'en')->getJson("/api/v1/categories/{$category->id}/form")->assertOk();
        $en->assertJsonPath('data.fields.0.label', 'Rooms')->assertJsonPath('data.fields.0.placeholder', 'اختر');
        $this->assertSame(['One', 'غرفتان'], array_column($en->json('data.fields.0.options'), 'name'));

        $ar = $this->withHeader('Accept-Language', 'ar')->getJson("/api/v1/categories/{$category->id}/form")->assertOk();
        $this->assertSame(['غرفة', 'غرفتان'], array_column($ar->json('data.fields.0.options'), 'name'));
    }

    public function test_a_field_with_an_unknown_stored_type_is_skipped_and_reported_not_a_500(): void
    {
        $category = Category::factory()->create();
        $this->field($category, 'سليم');
        $ghost = $this->field($category, 'شبح', 1);
        $ghostTypeId = FieldType::create(['key' => 'ghost_type'])->id;
        $ghost->update(['field_type_id' => $ghostTypeId]);
        app(CategoryTree::class)->forget();
        $reported = [];
        $this->app->make(ExceptionHandler::class)->reportable(function (Throwable $e) use (&$reported): void {
            $reported[] = $e;
        });

        $this->assertSame(['سليم'], $this->labels($category));
        $this->assertCount(1, $reported);
        $this->assertInstanceOf(InvalidArgumentException::class, $reported[0]);
    }

    public function test_a_field_without_settings_reads_the_same_from_a_warm_cache(): void
    {
        $category = Category::factory()->create();
        $this->field($category, 'اللون', 0, 'single_choice');
        $admin = $this->manager();

        $cold = $admin->getJson("/api/v1/admin/categories/{$category->id}/fields")->assertOk();
        $warm = $admin->getJson("/api/v1/admin/categories/{$category->id}/fields")->assertOk();
        $form = $this->getJson("/api/v1/categories/{$category->id}/form")->assertOk();

        $this->assertSame($cold->json('data'), $warm->json('data'));
        $this->assertSame([], $warm->json('data.0.settings'));
        $this->assertStringContainsString('"settings":{}', $warm->getContent());
        $this->assertArrayNotHasKey('settings', $form->json('data.fields.0'));
    }

    public function test_the_text_zero_is_kept_and_not_replaced_by_the_arabic_fallback(): void
    {
        $category = Category::factory()->create();
        CategoryField::factory()->create(['category_id' => $category->id, 'label' => ['ar' => 'عربي', 'en' => '0'], 'placeholder' => ['ar' => 'س', 'en' => '0']]);

        $this->withHeader('Accept-Language', 'en')->getJson("/api/v1/categories/{$category->id}/form")->assertOk()
            ->assertJsonPath('data.fields.0.label', '0')->assertJsonPath('data.fields.0.placeholder', '0');
    }
}
