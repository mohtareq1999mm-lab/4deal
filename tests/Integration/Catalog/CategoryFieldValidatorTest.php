<?php

namespace Tests\Integration\Catalog;

use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Modules\Admin\Models\Admin;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Catalog\Services\CategoryFieldService;
use Modules\Catalog\Services\CategoryFieldValidator;
use Modules\Catalog\Services\CategoryPostingRules;
use Modules\Catalog\Services\CategoryService;
use Modules\Catalog\Services\CategoryTree;
use Tests\TestCase;

class CategoryFieldValidatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CategoryTree::class)->forget();
    }

    public function test_t_c_e2_06_06_field_changes_touch_no_value_rows(): void
    {
        Schema::create('fake_ad_values', function ($table) {
            $table->temporary();
            $table->id();
            $table->unsignedBigInteger('category_field_id');
            $table->string('value');
        });
        $main = Category::factory()->create();
        $sub = Category::factory()->childOf($main)->create();
        $field = CategoryField::factory()->for($main)->ofType('short_text')->create(['label' => ['ar' => 'قديم']]);
        $option = CategoryFieldOption::factory()->create(['category_field_id' => CategoryField::factory()->for($main)->ofType('single_choice')->create()->id]);
        DB::table('fake_ad_values')->insert(['category_field_id' => $field->id, 'value' => 'x']);
        $service = app(CategoryFieldService::class);
        $validator = app(CategoryFieldValidator::class);
        $admin = Admin::factory()->create();
        $before = DB::table('fake_ad_values')->get()->all();

        $validator->rules($sub);
        $service->update($admin, $field, ['label' => ['ar' => 'جديد'], 'is_required' => true]);
        $this->assertSame([$field->id], $validator->missingRequired($sub, []));
        $service->hideOption($admin, $option);
        $service->hide($admin, $field);
        $this->assertSame([], $validator->missingRequired($sub, []));
        $validator->galleryRules($sub);

        $this->assertEquals($before, DB::table('fake_ad_values')->get()->all());
        $this->assertSame(1, DB::table('fake_ad_values')->count());
        DB::statement('DROP TEMPORARY TABLE fake_ad_values');
    }

    public function test_the_rules_follow_the_cached_form_of_a_real_category(): void
    {
        $main = Category::factory()->create();
        $sub = Category::factory()->childOf($main)->create();
        $inherited = CategoryField::factory()->for($main)->ofType('short_text')->create(['is_required' => true]);
        $choice = CategoryField::factory()->for($sub)->ofType('single_choice')->create();
        $shown = CategoryFieldOption::factory()->create(['category_field_id' => $choice->id]);
        $hidden = CategoryFieldOption::factory()->hidden()->create(['category_field_id' => $choice->id]);
        $validator = app(CategoryFieldValidator::class);

        $this->assertSame(["values.{$inherited->id}", "values.{$choice->id}"], array_keys($validator->rules($sub)));
        $this->assertTrue(Validator::make(['values' => [$inherited->id => 'a', $choice->id => $shown->id]], $validator->rules($sub))->passes());
        $this->assertFalse(Validator::make(['values' => [$inherited->id => 'a', $choice->id => $hidden->id]], $validator->rules($sub))->passes());
        $this->assertSame([$inherited->id], $validator->missingRequired($sub, [$choice->id => $shown->id]));
    }

    public function test_t_c_e2_06_11_editing_an_ad_in_a_hidden_category_passes_the_keep_check(): void
    {
        $main = Category::factory()->create();
        $required = CategoryField::factory()->for($main)->ofType('short_text')->create(['is_required' => true]);
        $hiddenLeaf = Category::factory()->childOf($main)->hidden()->create();
        $rules = app(CategoryPostingRules::class);
        $validator = app(CategoryFieldValidator::class);

        $rules->assertCanKeepAd($hiddenLeaf->id);
        $this->assertSame(["values.{$required->id}"], array_keys($validator->rules($hiddenLeaf)));
        $this->assertSame([$required->id], $validator->missingRequired($hiddenLeaf, []));

        $this->expectException(ApiException::class);
        $rules->assertCanReceiveNewAd($hiddenLeaf->id);
    }

    public function test_t_c_e2_06_09_and_10_a_real_move_changes_the_inherited_fields(): void
    {
        $oldMain = Category::factory()->create();
        $newMain = Category::factory()->create();
        $leaf = Category::factory()->childOf($oldMain)->create();
        $oldField = CategoryField::factory()->for($oldMain)->ofType('short_text')->create();
        $newField = CategoryField::factory()->for($newMain)->ofType('short_text')->create(['is_required' => true]);
        $validator = app(CategoryFieldValidator::class);
        $values = [$oldField->id => 'old'];

        $this->assertSame(["values.{$oldField->id}"], array_keys($validator->rules($leaf)));
        $this->assertSame([], $validator->missingRequired($leaf, $values));

        app(CategoryService::class)->move(Admin::factory()->create(), $leaf, $newMain->id);
        $leaf->refresh();

        $check = Validator::make(['values' => $values + [$newField->id => 'new']], $validator->rules($leaf));
        $this->assertSame(["values.{$newField->id}"], array_keys($validator->rules($leaf)));
        $this->assertTrue($check->passes());
        $this->assertSame([$newField->id => 'new'], $check->validated()['values']);
        $this->assertSame([$newField->id], $validator->missingRequired($leaf, $values));
    }
}
