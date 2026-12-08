<?php

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Contracts\CategoryUsage;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CategoriesEndpointTest extends TestCase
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
     * A real file on disk, so the server sees its content (fake files take their type from the name).
     */
    private function realFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cat');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(string $arabic, ?int $parentId = null, array $extra = []): array
    {
        return ['name' => ['ar' => $arabic], 'image' => UploadedFile::fake()->image('cover.jpg', 40, 40), 'parent_id' => $parentId] + $extra;
    }

    private function createCategory(TestCase $admin, string $arabic, ?int $parentId = null): int
    {
        return $admin->postJson('/api/v1/admin/categories', $this->payload($arabic, $parentId))->assertCreated()->json('data.id');
    }

    public function test_t_c_e2_01_01_categories_nest_to_any_depth_up_to_max_depth(): void
    {
        $admin = $this->manager();
        $parentId = null;

        foreach (['أ', 'ب', 'ج', 'د', 'هـ'] as $name) {
            $parentId = $this->createCategory($admin, $name, $parentId);
        }

        $this->assertDatabaseCount('categories', 5);

        config(['catalog.max_depth' => 3]);
        $level3 = Category::where('name->ar', 'ج')->value('id');
        $level2 = Category::where('name->ar', 'ب')->value('id');

        $admin->postJson('/api/v1/admin/categories', $this->payload('داخل', $level2))->assertCreated();
        $admin->postJson('/api/v1/admin/categories', $this->payload('أعمق', $level3))
            ->assertUnprocessable()->assertJsonPath('code', 'catalog.max_depth_exceeded');
        $this->assertDatabaseCount('categories', 6);
        $this->assertCount(6, Storage::disk('media')->allFiles('categories'));
    }

    public function test_t_c_e2_01_01_null_max_depth_allows_a_deep_chain(): void
    {
        config(['catalog.max_depth' => null]);
        $admin = $this->manager();
        $parentId = null;

        foreach (range(1, 8) as $level) {
            $parentId = $this->createCategory($admin, "مستوى $level", $parentId);
        }

        $this->assertDatabaseCount('categories', 8);
    }

    public function test_t_c_e2_01_13_admin_routes_need_a_login(): void
    {
        $this->getJson('/api/v1/admin/categories')->assertUnauthorized();
        $this->postJson('/api/v1/admin/categories', $this->payload('سيارات'))->assertUnauthorized();
        $this->assertDatabaseCount('categories', 0);
    }

    public function test_t_c_e2_01_05_failed_old_image_delete_still_returns_ok_and_keeps_the_new_row(): void
    {
        $admin = $this->manager();
        $id = $this->createCategory($admin, 'سيارات');
        $oldPath = Category::findOrFail($id)->image_path;
        $disk = Mockery::mock(Storage::disk('media'))->makePartial();
        $disk->shouldReceive('delete')->with($oldPath)->andThrow(new RuntimeException('disk down'));
        Storage::set('media', $disk);

        $admin->postJson("/api/v1/admin/categories/$id/image", ['image' => UploadedFile::fake()->image('b.png')])->assertOk();

        $newPath = Category::findOrFail($id)->image_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('media')->assertExists($newPath);
    }

    public function test_t_c_e2_01_02_arabic_name_and_image_are_required(): void
    {
        $admin = $this->manager();

        $admin->postJson('/api/v1/admin/categories', ['name' => ['en' => 'Cars'], 'image' => UploadedFile::fake()->image('a.jpg')])
            ->assertUnprocessable()->assertJsonPath('code', 'validation.arabic_required');
        $admin->postJson('/api/v1/admin/categories', ['name' => ['ar' => 'Cars'], 'image' => UploadedFile::fake()->image('a.jpg')])
            ->assertUnprocessable()->assertJsonPath('code', 'validation.arabic_required');
        $admin->postJson('/api/v1/admin/categories', ['name' => ['ar' => 'سيارات']])
            ->assertUnprocessable()->assertJsonPath('code', 'validation.failed')->assertJsonStructure(['errors' => ['image']]);

        $this->assertDatabaseCount('categories', 0);
    }

    public function test_t_c_e2_01_03_image_is_checked_by_content_and_size_and_stored_on_media_disk(): void
    {
        $admin = $this->manager();
        $svg = $this->realFile('cover.png', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $text = $this->realFile('cover.jpg', 'not an image at all');
        $tooBig = UploadedFile::fake()->image('big.jpg', 10, 10)->size(2049);

        foreach ([$svg, $text, $tooBig] as $bad) {
            $admin->postJson('/api/v1/admin/categories', ['name' => ['ar' => 'سيارات'], 'image' => $bad])
                ->assertUnprocessable()->assertJsonPath('code', 'validation.failed')->assertJsonStructure(['errors' => ['image']]);
        }

        $this->assertSame([], Storage::disk('media')->allFiles());

        foreach (['jpg' => 'jpg', 'png' => 'png', 'webp' => 'webp'] as $name => $extension) {
            $id = $admin->postJson('/api/v1/admin/categories', ['name' => ['ar' => "قسم $name"], 'image' => UploadedFile::fake()->image("cover.$name", 20, 20)])
                ->assertCreated()->json('data.id');
            $path = Category::findOrFail($id)->image_path;

            $this->assertStringStartsWith('categories/', $path);
            $this->assertStringEndsWith(".$extension", $path);
            Storage::disk('media')->assertExists($path);
        }
    }

    public function test_t_c_e2_01_04_public_tree_returns_names_in_request_language_with_fallback(): void
    {
        $parent = Category::factory()->create(['name' => ['ar' => 'سيارات', 'en' => 'Cars']]);
        Category::factory()->childOf($parent)->create(['name' => ['ar' => 'مستعملة']]);

        $this->withHeader('Accept-Language', 'en')->getJson('/api/v1/categories')->assertOk()
            ->assertJsonPath('data.0.name', 'Cars')
            ->assertJsonPath('data.0.children.0.name', 'مستعملة')
            ->assertJsonMissingPath('data.0.is_hidden');
        $this->withHeader('Accept-Language', 'ar')->getJson('/api/v1/categories')->assertOk()
            ->assertJsonPath('data.0.name', 'سيارات')
            ->assertJsonPath('data.0.children.0.can_hold_ads', true)
            ->assertJsonPath('data.0.can_hold_ads', false);
    }

    public function test_t_c_e2_01_05_admin_creates_edits_and_replaces_image(): void
    {
        $admin = $this->manager();
        $id = $admin->postJson('/api/v1/admin/categories', ['name' => ['ar' => 'سيارات', 'en' => 'Cars', 'fr' => 'Voitures'], 'image' => UploadedFile::fake()->image('a.jpg')])
            ->assertCreated()->assertJsonPath('data.name', ['ar' => 'سيارات', 'en' => 'Cars'])->json('data.id');
        $oldPath = Category::findOrFail($id)->image_path;

        $this->assertSame(['ar', 'en'], array_keys(Category::findOrFail($id)->getTranslations('name')));

        $admin->patchJson("/api/v1/admin/categories/$id", ['name' => ['ar' => 'مركبات']])
            ->assertOk()->assertJsonPath('data.name', ['ar' => 'مركبات', 'en' => null]);

        $admin->postJson("/api/v1/admin/categories/$id/image", ['image' => UploadedFile::fake()->image('b.png')])->assertOk();
        $newPath = Category::findOrFail($id)->image_path;

        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('media')->assertMissing($oldPath);
        Storage::disk('media')->assertExists($newPath);

        $admin->postJson("/api/v1/admin/categories/$id/image", ['image' => $this->realFile('c.png', 'junk')])->assertUnprocessable();
        $this->assertSame($newPath, Category::findOrFail($id)->image_path);

        $admin->getJson('/api/v1/admin/categories')->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.name.ar', 'مركبات')->assertJsonPath('data.0.is_hidden', false);
    }

    public function test_t_c_e2_01_06_reorder_needs_the_exact_sibling_list(): void
    {
        $admin = $this->manager();
        $first = $this->createCategory($admin, 'أول');
        $second = $this->createCategory($admin, 'ثان');
        $child = $this->createCategory($admin, 'فرع', $first);

        $admin->putJson('/api/v1/admin/categories/reorder', ['parent_id' => null, 'ids' => [$second, $first]])->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.categories_reordered'));
        $admin->getJson('/api/v1/admin/categories')->assertJsonPath('data.0.id', $second)->assertJsonPath('data.1.id', $first);

        foreach ([[$first], [$first, $second, $child], [$first, $first], [$first, 9999]] as $ids) {
            $admin->putJson('/api/v1/admin/categories/reorder', ['parent_id' => null, 'ids' => $ids])->assertUnprocessable();
        }

        $admin->putJson('/api/v1/admin/categories/reorder', ['parent_id' => $first, 'ids' => [$second]])
            ->assertUnprocessable()->assertJsonPath('code', 'validation.failed');
        $this->assertSame(1, Category::findOrFail($first)->position);
    }

    public function test_t_c_e2_01_11_category_with_ads_cannot_get_children(): void
    {
        $withAds = Category::factory()->create();
        $without = Category::factory()->create();
        $this->app->instance(CategoryUsage::class, new class($withAds->id) implements CategoryUsage
        {
            public function __construct(private int $id) {}

            public function hasAds(Category $category): bool
            {
                return $category->id === $this->id;
            }
        });
        $admin = $this->manager();

        $admin->postJson('/api/v1/admin/categories', $this->payload('فرع', $withAds->id))
            ->assertStatus(409)->assertJsonPath('code', 'catalog.category_has_ads');
        $this->assertSame(0, Category::where('parent_id', $withAds->id)->count());
        $this->assertSame([], Storage::disk('media')->allFiles());

        $admin->postJson('/api/v1/admin/categories', $this->payload('فرع', $without->id))->assertCreated();
    }

    public function test_t_c_e2_01_13_every_write_is_audited_and_needs_categories_manage(): void
    {
        $admin = $this->manager();
        $id = $this->createCategory($admin, 'سيارات');
        $other = $this->createCategory($admin, 'عقارات');
        $admin->patchJson("/api/v1/admin/categories/$id", ['name' => ['ar' => 'مركبات']])->assertOk();
        $admin->postJson("/api/v1/admin/categories/$id/image", ['image' => UploadedFile::fake()->image('b.png')])->assertOk();
        $admin->putJson('/api/v1/admin/categories/reorder', ['parent_id' => null, 'ids' => [$other, $id]])->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null)->assertJsonPath('message', __('messages.categories_reordered'));

        foreach (['category.created' => 2, 'category.updated' => 1, 'category.image_replaced' => 1, 'category.reordered' => 1] as $event => $count) {
            $this->assertSame($count, AuditEntry::where('event', $event)->count(), $event);
        }

        $this->assertArrayHasKey('الاسم', AuditEntry::where('event', 'category.updated')->firstOrFail()->properties['new']);

        $auditedBefore = AuditEntry::count();
        $guest = $this->actingAsAdminWith([]);
        $guest->getJson('/api/v1/admin/categories')->assertForbidden();
        $guest->postJson('/api/v1/admin/categories', $this->payload('جديد'))->assertForbidden();
        $guest->patchJson("/api/v1/admin/categories/$id", ['name' => ['ar' => 'x']])->assertForbidden();
        $guest->postJson("/api/v1/admin/categories/$id/image", ['image' => UploadedFile::fake()->image('b.png')])->assertForbidden();
        $guest->putJson('/api/v1/admin/categories/reorder', ['parent_id' => null, 'ids' => [$id, $other]])->assertForbidden();
        $this->assertSame($auditedBefore, AuditEntry::count());
    }
}
