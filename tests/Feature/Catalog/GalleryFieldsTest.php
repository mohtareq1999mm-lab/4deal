<?php

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Services\CategoryTree;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GalleryFieldsTest extends TestCase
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

    private function createCategory(string $arabic, ?int $parentId = null): int
    {
        return $this->manager()->postJson('/api/v1/admin/categories', ['name' => ['ar' => $arabic], 'image' => UploadedFile::fake()->image('c.jpg', 40, 40), 'parent_id' => $parentId])
            ->assertCreated()->json('data.id');
    }

    private function systemField(int $categoryId): CategoryField
    {
        return CategoryField::where('category_id', $categoryId)->where('is_system', true)->firstOrFail();
    }

    private function move(int $categoryId, ?int $parentId): void
    {
        $this->manager()->postJson("/api/v1/admin/categories/$categoryId/move", ['parent_id' => $parentId])->assertOk();
    }

    /**
     * @return array<string, mixed>
     */
    private function gallery(int $categoryId): array
    {
        return $this->getJson("/api/v1/categories/$categoryId/form")->assertOk()->json('data.gallery');
    }

    /**
     * @return array<string, mixed>
     */
    private function adminField(int $categoryId, int $fieldId): array
    {
        $fields = $this->manager()->getJson("/api/v1/admin/categories/$categoryId/fields")->assertOk()->json('data');

        return collect($fields)->firstWhere('id', $fieldId);
    }

    public function test_t_c_e2_04_01_admin_sets_max_files_and_size_per_category(): void
    {
        $first = $this->createCategory('عقارات');
        $second = $this->createCategory('سيارات');
        $admin = $this->manager();
        $url = fn (int $id): string => "/api/v1/admin/category-fields/$id";

        $admin->patchJson($url($this->systemField($first)->id), ['settings' => ['max_files' => '4', 'max_size_mb' => 3]])
            ->assertOk()->assertJsonPath('data.settings.max_files', 4)->assertJsonPath('data.settings.max_size_mb', 3);
        $admin->patchJson($url($this->systemField($second)->id), ['settings' => ['max_files' => 20]])->assertOk();

        $this->assertSame(['max_files' => 4, 'max_size_mb' => 3], array_intersect_key($this->gallery($first)['limits'], ['max_files' => 0, 'max_size_mb' => 0]));
        $this->assertSame(['max_files' => 20, 'max_size_mb' => 5], array_intersect_key($this->gallery($second)['limits'], ['max_files' => 0, 'max_size_mb' => 0]));

        foreach ([['max_files' => 31], ['max_files' => 0], ['max_size_mb' => 21], ['max_size_mb' => 'big'], ['mode' => 'upload']] as $bad) {
            $admin->patchJson($url($this->systemField($first)->id), ['settings' => $bad])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        }

        $admin->patchJson($url($this->systemField($first)->id), ['settings' => ['max_files' => null]])->assertOk();
        $this->assertSame(10, $this->gallery($first)['limits']['max_files'], 'empty again: the setting applies');

        $body = ['field_type' => 'video', 'label' => ['ar' => 'فيديو'], 'settings' => ['mode' => 'link', 'max_files' => 2, 'max_size_mb' => 100]];
        $videoId = $admin->postJson("/api/v1/admin/categories/$first/fields", $body)->assertCreated()->assertJsonPath('data.settings.mode', 'link')->json('data.id');
        $admin->postJson("/api/v1/admin/categories/$first/fields", ['field_type' => 'video', 'label' => ['ar' => 'فيديو آخر'], 'settings' => ['mode' => 'tv']])->assertStatus(422);
        $admin->postJson("/api/v1/admin/categories/$first/fields", ['field_type' => 'video', 'label' => ['ar' => 'فيديو ثالث']])->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonStructure(['errors' => ['settings.mode']]);
        $admin->postJson("/api/v1/admin/categories/$first/fields", ['field_type' => 'images', 'label' => ['ar' => 'صور إضافية'], 'settings' => ['max_files' => 5]])->assertCreated();

        $field = collect($this->getJson("/api/v1/categories/$first/form")->assertOk()->json('data.fields'))->firstWhere('id', $videoId);
        $this->assertSame(['mode' => 'link', 'max_files' => 2, 'max_size_mb' => 100, 'formats' => ['mp4'], 'link_hosts' => ['youtube']], $field['limits']);
    }

    public function test_t_c_e2_04_05_main_category_gets_a_system_images_field_that_cannot_be_hidden(): void
    {
        $mainId = $this->createCategory('عقارات');
        $subId = $this->createCategory('شقق', $mainId);
        $field = $this->systemField($mainId);

        $this->assertSame(['الصور', 'Images'], [$field->getTranslation('label', 'ar'), $field->getTranslation('label', 'en')]);
        $this->assertTrue($field->is_system);
        $this->assertFalse($field->is_required);
        $this->assertNull($field->settings);
        $this->assertSame('images', $field->fieldType->key);
        $this->assertSame(0, CategoryField::where('category_id', $subId)->count(), 'only main categories get one');

        $admin = $this->manager();
        $admin->postJson("/api/v1/admin/category-fields/{$field->id}/hide")->assertStatus(409)->assertJsonPath('code', 'catalog.system_field');
        $this->assertNull($field->fresh()->hidden_at);

        $listed = $this->adminField($mainId, $field->id);
        $this->assertTrue($listed['is_system']);
        $this->assertTrue($listed['is_active']);
        $this->assertSame('images', $listed['field_type']);
    }

    public function test_t_c_e2_04_06_every_level_shows_the_main_category_gallery_config(): void
    {
        $mainId = $this->createCategory('عقارات');
        $subId = $this->createCategory('شقق', $mainId);
        $leafId = $this->createCategory('شقق للبيع', $subId);
        $field = $this->systemField($mainId);
        $this->manager()->patchJson("/api/v1/admin/category-fields/{$field->id}", ['settings' => ['max_files' => 6, 'max_size_mb' => 2]])->assertOk();

        $expected = ['field_id' => $field->id, 'label' => 'Images', 'is_required' => false, 'limits' => ['max_files' => 6, 'max_size_mb' => 2, 'formats' => ['jpg', 'png', 'webp']]];

        foreach ([$mainId, $subId, $leafId] as $id) {
            $this->assertSame($expected, $this->withHeader('Accept-Language', 'en')->getJson("/api/v1/categories/$id/form")->assertOk()->json('data.gallery'));
        }

        $this->assertSame('الصور', $this->withHeader('Accept-Language', 'ar')->getJson("/api/v1/categories/$leafId/form")->json('data.gallery.label'));
        $this->assertSame([], $this->getJson("/api/v1/categories/$leafId/form")->json('data.fields'), 'the gallery is not one of the merged fields');
    }

    public function test_t_c_e2_04_07_category_moved_to_the_top_gets_or_reuses_its_own_images_field(): void
    {
        $other = Category::factory()->create();
        $sub = Category::factory()->childOf($other)->create();

        $this->assertSame(0, CategoryField::where('is_system', true)->count());
        $this->move($sub->id, null);

        $created = $this->systemField($sub->id);
        $this->assertNull($created->settings, 'a new field has empty limits');
        $this->assertSame($created->id, $this->gallery($sub->id)['field_id']);

        $this->manager()->patchJson("/api/v1/admin/category-fields/{$created->id}", ['settings' => ['max_files' => 7], 'is_required' => true])->assertOk();
        $this->move($sub->id, $other->id);
        $this->move($sub->id, null);

        $this->assertSame(1, CategoryField::where('category_id', $sub->id)->where('is_system', true)->count(), 'reused, not created twice');
        $this->assertSame(['id' => $created->id, 'max_files' => 7, 'required' => true], ['id' => $this->systemField($sub->id)->id, 'max_files' => $this->systemField($sub->id)->settings['max_files'], 'required' => $this->gallery($sub->id)['is_required']]);
    }

    public function test_t_c_e2_04_09_main_category_moved_under_another_uses_the_new_gallery_config_and_its_own_field_is_shown_inactive(): void
    {
        $firstId = $this->createCategory('عقارات');
        $secondId = $this->createCategory('سيارات');
        $first = $this->systemField($firstId);
        $second = $this->systemField($secondId);
        $admin = $this->manager();
        $admin->patchJson("/api/v1/admin/category-fields/{$first->id}", ['settings' => ['max_files' => 4]])->assertOk();
        $admin->patchJson("/api/v1/admin/category-fields/{$second->id}", ['settings' => ['max_files' => 8]])->assertOk();

        $this->assertSame(4, $this->gallery($firstId)['limits']['max_files']);

        $this->move($firstId, $secondId);

        $gallery = $this->gallery($firstId);
        $this->assertSame([$second->id, 8], [$gallery['field_id'], $gallery['limits']['max_files']], 'the new main category applies at once');
        $own = $this->adminField($firstId, $first->id);
        $this->assertFalse($own['is_active']);
        $this->assertTrue($own['is_system']);

        $admin->patchJson("/api/v1/admin/category-fields/{$first->id}", ['settings' => ['max_files' => 12]])->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertSame(8, $this->gallery($firstId)['limits']['max_files'], 'an edit to the inactive field changes nothing yet');

        $this->move($firstId, null);

        $this->assertSame([$first->id, 12], [$this->gallery($firstId)['field_id'], $this->gallery($firstId)['limits']['max_files']]);
        $this->assertTrue($this->adminField($firstId, $first->id)['is_active']);
    }
}
