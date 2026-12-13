<?php

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Catalog\Services\CategoryTree;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CategoryFieldsTest extends TestCase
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

    /**
     * MySQL reorders the keys of a JSON column, so the stored settings are compared with sorted keys.
     *
     * @return array<string, mixed>
     */
    private function storedSettings(int $fieldId): array
    {
        $settings = CategoryField::find($fieldId)->settings;
        ksort($settings);

        return $settings;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function body(string $type, string $label, array $extra = []): array
    {
        return ['field_type' => $type, 'label' => ['ar' => $label, 'en' => 'Label'], ...$extra];
    }

    public function test_t_c_e2_03_01_admin_adds_a_field_with_label_placeholder_flags_and_order(): void
    {
        $category = Category::factory()->create();
        $admin = $this->manager();

        $first = $admin->postJson("/api/v1/admin/categories/{$category->id}/fields", $this->body('number', 'السعر', [
            'placeholder' => ['ar' => 'اكتب السعر', 'en' => 'Enter price'],
            'is_required' => true,
            'is_filterable' => true,
            'settings' => ['min' => 0, 'max' => 100, 'decimals' => 2],
        ]));
        $first->assertCreated()
            ->assertJsonPath('data.field_type', 'number')
            ->assertJsonPath('data.label.ar', 'السعر')
            ->assertJsonPath('data.label.en', 'Label')
            ->assertJsonPath('data.placeholder.ar', 'اكتب السعر')
            ->assertJsonPath('data.is_required', true)
            ->assertJsonPath('data.is_filterable', true)
            ->assertJsonPath('data.position', 0)
            ->assertJsonPath('data.settings.decimals', 2)
            ->assertJsonPath('data.inherited_from', null);
        $second = $admin->postJson("/api/v1/admin/categories/{$category->id}/fields", $this->body('short_text', 'الموديل'))->assertCreated();

        $this->assertSame(1, $second->json('data.position'));
        $this->assertFalse($second->json('data.is_required'));
        $this->assertSame([$first->json('data.id'), $second->json('data.id')], collect($admin->getJson("/api/v1/admin/categories/{$category->id}/fields")->assertOk()->json('data'))->pluck('id')->all());
    }

    public function test_t_c_e2_03_02_arabic_label_is_required_english_optional(): void
    {
        $category = Category::factory()->create();
        $admin = $this->manager();
        $url = "/api/v1/admin/categories/{$category->id}/fields";

        $admin->postJson($url, ['field_type' => 'short_text', 'label' => ['en' => 'Only English']])->assertStatus(422)->assertJsonPath('code', 'validation.arabic_required');
        $admin->postJson($url, ['field_type' => 'short_text', 'label' => ['ar' => 'english only']])->assertStatus(422)->assertJsonPath('code', 'validation.arabic_required');
        $admin->postJson($url, ['field_type' => 'short_text'])->assertStatus(422);
        $admin->postJson($url, ['field_type' => 'nope', 'label' => ['ar' => 'اسم']])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $admin->postJson($url, ['field_type' => 'short_text', 'label' => ['ar' => 'اسم']])->assertCreated()->assertJsonPath('data.label.en', null);
        $this->assertSame(1, CategoryField::count());
    }

    public function test_t_c_e2_03_03_only_number_choice_and_yes_no_can_be_filterable(): void
    {
        $category = Category::factory()->create();
        $admin = $this->manager();
        $url = "/api/v1/admin/categories/{$category->id}/fields";

        foreach (['short_text', 'long_text', 'date', 'images', 'video'] as $type) {
            $admin->postJson($url, $this->body($type, "حقل $type", ['is_filterable' => true] + ($type === 'video' ? ['settings' => ['mode' => 'both']] : [])))
                ->assertStatus(422)->assertJsonPath('code', 'catalog.field_not_filterable');
        }

        foreach (['number', 'single_choice', 'multi_choice', 'boolean'] as $type) {
            $admin->postJson($url, $this->body($type, "حقل $type", ['is_filterable' => true]))->assertCreated()->assertJsonPath('data.is_filterable', true);
        }

        $text = CategoryField::factory()->for($category)->create();
        $admin->patchJson("/api/v1/admin/category-fields/{$text->id}", ['is_filterable' => true])->assertStatus(422)->assertJsonPath('code', 'catalog.field_not_filterable');
        $this->assertFalse($text->fresh()->is_filterable);
    }

    public function test_t_c_e2_03_04_choice_field_has_its_own_options_in_two_languages(): void
    {
        $category = Category::factory()->create();
        $field = CategoryField::factory()->for($category)->ofType('single_choice')->create();
        $other = CategoryField::factory()->for($category)->ofType('single_choice')->create();
        $admin = $this->manager();

        $option = $admin->postJson("/api/v1/admin/category-fields/{$field->id}/options", ['name' => ['ar' => 'غرفة', 'en' => '1 room']])
            ->assertCreated()->assertJsonPath('data.name.ar', 'غرفة')->assertJsonPath('data.name.en', '1 room')->assertJsonPath('data.position', 0);
        $admin->postJson("/api/v1/admin/category-fields/{$field->id}/options", ['name' => ['ar' => 'غرفتان']])->assertCreated()->assertJsonPath('data.name.en', null)->assertJsonPath('data.position', 1);
        $admin->postJson("/api/v1/admin/category-fields/{$field->id}/options", ['name' => ['en' => 'x']])->assertStatus(422)->assertJsonPath('code', 'validation.arabic_required');
        $admin->patchJson('/api/v1/admin/category-field-options/'.$option->json('data.id'), ['name' => ['ar' => 'غرفة واحدة']])->assertOk()->assertJsonPath('data.name.ar', 'غرفة واحدة')->assertJsonPath('data.name.en', null);

        $this->assertSame(2, CategoryFieldOption::where('category_field_id', $field->id)->count());
        $this->assertSame(0, CategoryFieldOption::where('category_field_id', $other->id)->count());
        $listed = collect($admin->getJson("/api/v1/admin/categories/{$category->id}/fields")->json('data'))->firstWhere('id', $field->id);
        $this->assertCount(2, $listed['options']);

        $text = CategoryField::factory()->for($category)->create();
        $admin->postJson("/api/v1/admin/category-fields/{$text->id}/options", ['name' => ['ar' => 'خيار']])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
    }

    public function test_t_c_e2_03_05_same_type_in_two_categories_with_different_labels(): void
    {
        $one = Category::factory()->create();
        $two = Category::factory()->create();
        $admin = $this->manager();

        $admin->postJson("/api/v1/admin/categories/{$one->id}/fields", $this->body('number', 'المساحة'))->assertCreated();
        $admin->postJson("/api/v1/admin/categories/{$two->id}/fields", $this->body('number', 'السعة'))->assertCreated();
        $admin->postJson("/api/v1/admin/categories/{$two->id}/fields", $this->body('number', 'المساحة'))->assertCreated();

        $this->assertSame(['السعة', 'المساحة'], CategoryField::where('category_id', $two->id)->get()->map->getTranslation('label', 'ar')->all());
    }

    public function test_t_c_e2_03_06_duplicate_arabic_label_in_one_form_is_refused(): void
    {
        $main = Category::factory()->create();
        $sub = Category::factory()->childOf($main)->create();
        $leaf = Category::factory()->childOf($sub)->create();
        $sibling = Category::factory()->childOf($main)->create();
        CategoryField::factory()->for($main)->create(['label' => ['ar' => 'اللون']]);
        CategoryField::factory()->for($leaf)->create(['label' => ['ar' => 'الحجم']]);
        $admin = $this->manager();

        $admin->postJson("/api/v1/admin/categories/{$leaf->id}/fields", $this->body('short_text', 'اللون'))
            ->assertStatus(422)->assertJsonPath('code', 'catalog.label_taken')->assertJsonPath('errors.labels', ['اللون']);
        $admin->postJson("/api/v1/admin/categories/{$main->id}/fields", $this->body('short_text', 'الحجم'))
            ->assertStatus(422)->assertJsonPath('code', 'catalog.label_taken');
        $admin->postJson("/api/v1/admin/categories/{$sub->id}/fields", $this->body('short_text', 'اللون '))->assertStatus(422)->assertJsonPath('code', 'catalog.label_taken');
        $admin->postJson("/api/v1/admin/categories/{$sibling->id}/fields", $this->body('short_text', 'الحجم'))->assertCreated();

        $renamed = CategoryField::factory()->for($sub)->create(['label' => ['ar' => 'الوزن']]);
        $admin->patchJson("/api/v1/admin/category-fields/{$renamed->id}", ['label' => ['ar' => 'اللون']])->assertStatus(422)->assertJsonPath('code', 'catalog.label_taken');
        $admin->patchJson("/api/v1/admin/category-fields/{$renamed->id}", ['label' => ['ar' => 'الوزن'], 'is_required' => true])->assertOk()->assertJsonPath('data.is_required', true);
        $this->assertSame(1, CategoryField::where('category_id', $leaf->id)->count());
    }

    public function test_t_c_e2_03_07_form_follows_the_set_order_after_reorder(): void
    {
        $category = Category::factory()->create();
        [$a, $b, $c] = [
            CategoryField::factory()->for($category)->create(['position' => 0]),
            CategoryField::factory()->for($category)->create(['position' => 1]),
            CategoryField::factory()->for($category)->hidden()->create(['position' => 2]),
        ];
        $admin = $this->manager();
        $url = "/api/v1/admin/categories/{$category->id}/fields";

        $admin->putJson("$url/reorder", ['ids' => [$c->id, $a->id, $b->id]])->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.category_fields_reordered'));
        $this->assertSame([$c->id, $a->id, $b->id], collect($admin->getJson($url)->json('data'))->pluck('id')->all());

        $admin->putJson("$url/reorder", ['ids' => [$a->id, $b->id]])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $admin->putJson("$url/reorder", ['ids' => [$a->id, $b->id, $c->id, 999]])->assertStatus(422);
        $this->assertSame([$c->id, $a->id, $b->id], collect($admin->getJson($url)->json('data'))->pluck('id')->all());

        $option = CategoryFieldOption::factory()->create(['category_field_id' => CategoryField::factory()->for($category)->ofType('single_choice')]);
        $second = CategoryFieldOption::factory()->create(['category_field_id' => $option->category_field_id, 'position' => 1]);
        $admin->putJson("/api/v1/admin/category-fields/{$option->category_field_id}/options/reorder", ['ids' => [$second->id, $option->id]])->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.field_options_reordered'));
        $listed = collect($admin->getJson($url)->json('data'))->firstWhere('id', $option->category_field_id);
        $this->assertSame([$second->id, $option->id], collect($listed['options'])->pluck('id')->all());
    }

    public function test_t_c_e2_03_08_field_type_cannot_be_changed(): void
    {
        $field = CategoryField::factory()->create();
        $typeId = $field->field_type_id;

        $this->manager()->patchJson("/api/v1/admin/category-fields/{$field->id}", ['field_type' => 'number', 'label' => ['ar' => 'اسم جديد']])
            ->assertStatus(422)->assertJsonPath('code', 'validation.failed');

        $this->assertSame($typeId, $field->fresh()->field_type_id);
        $this->assertNotSame('اسم جديد', $field->fresh()->getTranslation('label', 'ar'));
    }

    public function test_t_c_e2_03_09_settings_are_checked_per_type(): void
    {
        $category = Category::factory()->create();
        $admin = $this->manager();
        $url = "/api/v1/admin/categories/{$category->id}/fields";

        $admin->postJson($url, $this->body('number', 'أ', ['settings' => ['min' => 10, 'max' => 5]]))->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonStructure(['errors' => ['settings.max']]);
        $admin->postJson($url, $this->body('number', 'ب', ['settings' => ['decimals' => 3]]))->assertStatus(422)->assertJsonStructure(['errors' => ['settings.decimals']]);
        $admin->postJson($url, $this->body('number', 'ت', ['settings' => ['min' => 'abc']]))->assertStatus(422)->assertJsonStructure(['errors' => ['settings.min']]);
        $admin->postJson($url, $this->body('short_text', 'ث', ['settings' => ['min' => 1]]))->assertStatus(422)->assertJsonStructure(['errors' => ['settings.min']]);
        $admin->postJson($url, $this->body('number', 'ج', ['settings' => ['color' => 'red']]))->assertStatus(422)->assertJsonStructure(['errors' => ['settings.color']]);
        $this->assertSame(0, CategoryField::count());

        $admin->postJson($url, $this->body('number', 'ح', ['settings' => ['min' => 5, 'max' => 5, 'decimals' => 0]]))->assertCreated();
        $admin->postJson($url, $this->body('number', 'خ', ['settings' => ['max' => 5]]))->assertCreated();
        $field = CategoryField::first();
        $admin->patchJson("/api/v1/admin/category-fields/{$field->id}", ['settings' => ['min' => 9, 'max' => 2]])->assertStatus(422);
        $admin->patchJson("/api/v1/admin/category-fields/{$field->id}", ['settings' => ['min' => 1, 'max' => 2, 'decimals' => 1]])->assertOk()->assertJsonPath('data.settings.decimals', 1);
    }

    public function test_t_c_e2_03_10_field_and_option_writes_are_audited(): void
    {
        $category = Category::factory()->create();
        $admin = $this->manager();
        $this->partialMock(CategoryTree::class, fn ($mock) => $mock->shouldReceive('forget')->times(11));

        $id = $admin->postJson("/api/v1/admin/categories/{$category->id}/fields", $this->body('single_choice', 'الغرف'))->json('data.id');
        $admin->patchJson("/api/v1/admin/category-fields/$id", ['label' => ['ar' => 'عدد الغرف']])->assertOk();
        $other = $admin->postJson("/api/v1/admin/categories/{$category->id}/fields", $this->body('short_text', 'الحي'))->json('data.id');
        $admin->putJson("/api/v1/admin/categories/{$category->id}/fields/reorder", ['ids' => [$other, $id]])->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.category_fields_reordered'));
        $admin->postJson("/api/v1/admin/category-fields/$id/hide")->assertOk();
        $admin->postJson("/api/v1/admin/category-fields/$id/show")->assertOk();
        $option = $admin->postJson("/api/v1/admin/category-fields/$id/options", ['name' => ['ar' => 'واحد']])->json('data.id');
        $admin->patchJson("/api/v1/admin/category-field-options/$option", ['name' => ['ar' => 'اثنان']])->assertOk();
        $admin->postJson("/api/v1/admin/category-field-options/$option/hide")->assertOk();
        $admin->postJson("/api/v1/admin/category-field-options/$option/show")->assertOk();
        $admin->putJson("/api/v1/admin/category-fields/$id/options/reorder", ['ids' => [$option]])->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.field_options_reordered'));

        $events = AuditEntry::where('event', 'like', 'category_field%')->orderBy('id')->pluck('event')->all();
        $this->assertSame([
            'category_field.created', 'category_field.updated', 'category_field.created', 'category_field.reordered', 'category_field.hidden', 'category_field.shown',
            'category_field_option.created', 'category_field_option.updated', 'category_field_option.hidden', 'category_field_option.shown', 'category_field_option.reordered',
        ], $events);
        $updated = AuditEntry::where('event', 'category_field.updated')->first();
        $this->assertSame('الغرف', $updated->properties['old']['اسم الحقل']['ar']);
        $this->assertSame('عدد الغرف', $updated->properties['new']['اسم الحقل']['ar']);
        $this->assertSame($id, (int) $updated->subject_id);
        $this->assertNotNull($updated->actor_id);
    }

    public function test_t_c_e2_06_01_removing_a_field_hides_it_and_keeps_the_row(): void
    {
        $category = Category::factory()->create();
        $field = CategoryField::factory()->for($category)->ofType('single_choice')->create();
        $option = CategoryFieldOption::factory()->create(['category_field_id' => $field->id]);
        $admin = $this->manager();

        $admin->postJson("/api/v1/admin/category-fields/{$field->id}/hide")->assertOk()->assertJsonPath('data.is_hidden', true);
        $admin->postJson("/api/v1/admin/category-fields/{$field->id}/hide")->assertOk();
        $admin->postJson("/api/v1/admin/category-field-options/{$option->id}/hide")->assertOk()->assertJsonPath('data.is_hidden', true);

        $this->assertNotNull($field->fresh()->hidden_at);
        $this->assertNotNull($option->fresh()->hidden_at);
        $this->assertSame(1, AuditEntry::where('event', 'category_field.hidden')->count());
        $listed = collect($admin->getJson("/api/v1/admin/categories/{$category->id}/fields")->json('data'));
        $this->assertTrue($listed->first()['is_hidden']);
        $this->assertTrue($listed->first()['options'][0]['is_hidden']);

        $admin->postJson("/api/v1/admin/category-fields/{$field->id}/show")->assertOk()->assertJsonPath('data.is_hidden', false);
        $this->assertNull($field->fresh()->hidden_at);
        $this->assertFalse(collect(app('router')->getRoutes()->getRoutes())->contains(fn ($route) => in_array('DELETE', $route->methods(), true) && str_contains($route->uri(), 'field')));
    }

    public function test_hiding_a_system_field_is_refused_and_a_hidden_clash_cannot_be_shown(): void
    {
        $category = Category::factory()->create();
        $system = CategoryField::factory()->for($category)->system()->create();
        $admin = $this->manager();

        $admin->postJson("/api/v1/admin/category-fields/{$system->id}/hide")->assertStatus(409)->assertJsonPath('code', 'catalog.system_field');
        $this->assertNull($system->fresh()->hidden_at);

        $hidden = CategoryField::factory()->for($category)->hidden()->create(['label' => ['ar' => 'اللون']]);
        CategoryField::factory()->for($category)->create(['label' => ['ar' => 'اللون']]);
        $admin->postJson("/api/v1/admin/category-fields/{$hidden->id}/show")->assertStatus(422)->assertJsonPath('code', 'catalog.label_taken');
    }

    public function test_settings_are_stored_as_numbers_and_patch_merges_over_stored_settings(): void
    {
        $category = Category::factory()->create();
        $admin = $this->manager();

        $id = $admin->postJson("/api/v1/admin/categories/{$category->id}/fields", $this->body('number', 'السعر', ['settings' => ['min' => '5', 'max' => '10.5', 'decimals' => '2']]))->assertCreated()->json('data.id');
        $this->assertSame(['decimals' => 2, 'max' => 10.5, 'min' => 5], $this->storedSettings($id));

        $admin->patchJson("/api/v1/admin/category-fields/$id", ['settings' => ['max' => '20']])->assertOk();
        $this->assertSame(['decimals' => 2, 'max' => 20, 'min' => 5], $this->storedSettings($id));

        $admin->patchJson("/api/v1/admin/category-fields/$id", ['settings' => ['min' => null]])->assertOk();
        $this->assertSame(['decimals' => 2, 'max' => 20], $this->storedSettings($id));
    }

    public function test_patch_that_changes_nothing_writes_no_audit_entry_and_keeps_the_cache(): void
    {
        $category = Category::factory()->create();
        $admin = $this->manager();
        $id = $admin->postJson("/api/v1/admin/categories/{$category->id}/fields", $this->body('number', 'السعر', ['settings' => ['min' => 1]]))->json('data.id');
        $this->partialMock(CategoryTree::class, fn ($mock) => $mock->shouldReceive('forget')->never());

        $admin->patchJson("/api/v1/admin/category-fields/$id", ['label' => ['ar' => ' السعر ', 'en' => 'Label'], 'settings' => ['min' => '1'], 'is_required' => false])->assertOk();

        $this->assertSame(0, AuditEntry::where('event', 'category_field.updated')->count());
    }

    public function test_repeat_hide_and_show_write_one_audit_entry_and_clear_the_cache_once(): void
    {
        $field = CategoryField::factory()->create();
        $option = CategoryFieldOption::factory()->create(['category_field_id' => CategoryField::factory()->ofType('single_choice')]);
        $admin = $this->manager();
        $this->partialMock(CategoryTree::class, fn ($mock) => $mock->shouldReceive('forget')->times(4));

        foreach ([1, 2] as $ignored) {
            $admin->postJson("/api/v1/admin/category-fields/{$field->id}/hide")->assertOk();
            $admin->postJson("/api/v1/admin/category-field-options/{$option->id}/hide")->assertOk();
        }

        $admin->postJson("/api/v1/admin/category-fields/{$field->id}/show")->assertOk();
        $admin->postJson("/api/v1/admin/category-fields/{$field->id}/show")->assertOk();
        $admin->postJson("/api/v1/admin/category-field-options/{$option->id}/show")->assertOk();
        $admin->postJson("/api/v1/admin/category-field-options/{$option->id}/show")->assertOk();

        $this->assertSame(1, AuditEntry::where('event', 'category_field.hidden')->count());
        $this->assertSame(1, AuditEntry::where('event', 'category_field.shown')->count());
        $this->assertSame(1, AuditEntry::where('event', 'category_field_option.hidden')->count());
        $this->assertSame(1, AuditEntry::where('event', 'category_field_option.shown')->count());
    }

    public function test_reorder_refuses_ids_that_belong_to_another_category_or_field(): void
    {
        $category = Category::factory()->create();
        $mine = CategoryField::factory()->for($category)->create(['position' => 0]);
        $foreign = CategoryField::factory()->for(Category::factory()->create())->create();
        $choice = CategoryField::factory()->for($category)->ofType('single_choice')->create();
        $ownOption = CategoryFieldOption::factory()->create(['category_field_id' => $choice->id]);
        $foreignOption = CategoryFieldOption::factory()->create(['category_field_id' => CategoryField::factory()->ofType('single_choice')]);
        $admin = $this->manager();

        $admin->putJson("/api/v1/admin/categories/{$category->id}/fields/reorder", ['ids' => [$mine->id, $foreign->id, $choice->id]])->assertStatus(422);
        $admin->putJson("/api/v1/admin/categories/{$category->id}/fields/reorder", ['ids' => [$foreign->id, $choice->id]])->assertStatus(422);
        $admin->putJson("/api/v1/admin/category-fields/{$choice->id}/options/reorder", ['ids' => [$foreignOption->id]])->assertStatus(422);
        $admin->putJson("/api/v1/admin/category-fields/{$choice->id}/options/reorder", ['ids' => [$ownOption->id, $foreignOption->id]])->assertStatus(422);

        $this->assertSame(0, AuditEntry::where('event', 'like', '%reordered')->count());
    }

    public function test_field_routes_need_categories_manage(): void
    {
        $category = Category::factory()->create();
        $field = CategoryField::factory()->for($category)->create();
        $outsider = $this->actingAsAdminWith([]);

        $outsider->getJson("/api/v1/admin/categories/{$category->id}/fields")->assertForbidden();
        $outsider->postJson("/api/v1/admin/categories/{$category->id}/fields", $this->body('short_text', 'س'))->assertForbidden();
        $outsider->patchJson("/api/v1/admin/category-fields/{$field->id}", ['is_required' => true])->assertForbidden();
        $outsider->postJson("/api/v1/admin/category-fields/{$field->id}/hide")->assertForbidden();
        $this->manager()->getJson('/api/v1/admin/categories/99999/fields')->assertNotFound();
    }
}
