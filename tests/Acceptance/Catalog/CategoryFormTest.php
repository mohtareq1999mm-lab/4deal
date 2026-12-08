<?php

namespace Tests\Acceptance\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * An Admin builds forms through the API; the public form schema shows them (E2-03, E2-05).
 */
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

    private function admin(): static
    {
        $role = Role::firstOrCreate(['name' => 'مدير التصنيفات', 'guard_name' => 'admin']);
        $role->syncPermissions(['categories.manage']);
        $admin = Admin::first() ?? Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    private function addField(Category $category, string $type, string $label, array $extra = []): int
    {
        return $this->admin()->postJson("/api/v1/admin/categories/{$category->id}/fields", ['field_type' => $type, 'label' => ['ar' => $label], ...$extra])->assertCreated()->json('data.id');
    }

    /**
     * @return list<string>
     */
    private function publicLabels(Category $category): array
    {
        return array_column($this->withHeader('Accept-Language', 'ar')->getJson("/api/v1/categories/{$category->id}/form")->assertOk()->json('data.fields'), 'label');
    }

    public function test_t_c_e2_03_11_admin_builds_a_form_and_the_public_form_shows_it_in_order(): void
    {
        $main = Category::factory()->create();
        $leaf = Category::factory()->childOf($main)->create();

        $rooms = $this->addField($leaf, 'single_choice', 'عدد الغرف', ['is_required' => true, 'is_filterable' => true]);
        $area = $this->addField($leaf, 'number', 'المساحة', ['settings' => ['min' => 10, 'max' => 500, 'decimals' => 0]]);
        $note = $this->addField($leaf, 'long_text', 'ملاحظات');
        $one = $this->admin()->postJson("/api/v1/admin/category-fields/$rooms/options", ['name' => ['ar' => 'غرفة']])->assertCreated()->json('data.id');
        $this->admin()->postJson("/api/v1/admin/category-fields/$rooms/options", ['name' => ['ar' => 'غرفتان']])->assertCreated();
        $this->admin()->postJson("/api/v1/admin/category-fields/$rooms/options", ['name' => ['ar' => 'مخفي']])->assertCreated();
        $this->admin()->postJson("/api/v1/admin/category-field-options/$one/hide")->assertOk();

        $this->assertSame(['عدد الغرف', 'المساحة', 'ملاحظات'], $this->publicLabels($leaf));

        $this->admin()->putJson("/api/v1/admin/categories/{$leaf->id}/fields/reorder", ['ids' => [$note, $rooms, $area]])->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.category_fields_reordered'));
        $this->admin()->postJson("/api/v1/admin/category-fields/$area/hide")->assertOk();

        $response = $this->withHeader('Accept-Language', 'ar')->getJson("/api/v1/categories/{$leaf->id}/form")->assertOk();
        $this->assertSame(['ملاحظات', 'عدد الغرف'], array_column($response->json('data.fields'), 'label'));
        $this->assertSame(['غرفتان', 'مخفي'], array_column($response->json('data.fields.1.options'), 'name'));
        $response->assertJsonPath('data.fields.1.is_required', true)->assertJsonPath('data.category.can_hold_ads', true);
    }

    public function test_t_c_e2_01_14_admin_builds_a_three_level_tree_and_the_public_sees_it(): void
    {
        $image = fn () => UploadedFile::fake()->image('c.jpg');
        $make = fn (string $name, ?int $parent) => $this->admin()->post('/api/v1/admin/categories', ['name' => ['ar' => $name], 'parent_id' => $parent, 'image' => $image()], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $main = $make('عقارات', null);
        $mid = $make('شقق', $main);
        $leaf = $make('شقق للبيع', $mid);

        $tree = $this->withHeader('Accept-Language', 'ar')->getJson('/api/v1/categories')->assertOk()->json('data');

        $this->assertSame([$main], array_column($tree, 'id'));
        $this->assertSame([$mid], array_column($tree[0]['children'], 'id'));
        $this->assertSame([$leaf], array_column($tree[0]['children'][0]['children'], 'id'));
        $this->assertTrue($tree[0]['children'][0]['children'][0]['can_hold_ads']);
        $this->assertFalse($tree[0]['can_hold_ads']);
    }

    public function test_t_c_e2_05_07_three_level_inheritance_end_to_end(): void
    {
        $main = Category::factory()->create();
        $mid = Category::factory()->childOf($main)->create();
        $leaf = Category::factory()->childOf($mid)->create();

        $top = $this->addField($main, 'short_text', 'الحالة');
        $this->addField($mid, 'short_text', 'النوع');
        $this->addField($leaf, 'short_text', 'اللون');
        $this->assertSame(['الحالة', 'النوع', 'اللون'], $this->publicLabels($leaf));

        $this->admin()->patchJson("/api/v1/admin/category-fields/$top", ['label' => ['ar' => 'الوضع']])->assertOk();
        $this->assertSame(['الوضع', 'النوع', 'اللون'], $this->publicLabels($leaf));
        $this->assertSame(['الوضع', 'النوع'], $this->publicLabels($mid));

        $rows = $this->admin()->getJson("/api/v1/admin/categories/{$leaf->id}/fields")->assertOk()->json('data');
        $this->assertSame([$main->id, $mid->id, null], array_map(fn (array $row): ?int => $row['inherited_from']['id'] ?? null, $rows));

        $this->admin()->postJson("/api/v1/admin/category-fields/$top/hide")->assertOk();
        $this->assertSame(['النوع', 'اللون'], $this->publicLabels($leaf));

        $this->admin()->postJson("/api/v1/admin/categories/{$mid->id}/move", ['parent_id' => null])->assertOk();
        $this->assertSame(['النوع', 'اللون'], $this->publicLabels($leaf));
        $this->admin()->postJson("/api/v1/admin/category-fields/$top/show")->assertOk();
        $this->assertSame(['النوع', 'اللون'], $this->publicLabels($leaf));
    }
}
