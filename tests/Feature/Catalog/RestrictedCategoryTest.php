<?php

namespace Tests\Feature\Catalog;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E4-03-01, 02, 04, 05, 06, 07: the restricted flag and the free-ad refusal. TC-E4-03-03 (a package unlocks the
 * category) is in `Tests\Feature\Ads\PaidAdTest`.
 */
class RestrictedCategoryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Location $area;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        $this->artisan('permissions:sync')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00:00', 'UTC'));
        $this->area = Location::factory()->areaOf(Location::factory()->create())->create();
        app(LocationTree::class)->forget();
        $this->user = User::factory()->create(['status' => UserStatus::Active]);
        app(CategoryTree::class)->forget();
    }

    private function as(User|Admin $subject): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($subject));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function asAdminWith(array $permissions): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);

        return $this->as(Admin::factory()->create()->assignRole($role));
    }

    private function restrictedLeaf(): Category
    {
        return Category::factory()->childOf(Category::factory()->create(['restricted' => true]))->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function body(int $categoryId): array
    {
        return [
            'category_id' => $categoryId,
            'title' => 'عنوان الإعلان الجديد',
            'description' => 'وصف الإعلان.',
            'price' => 100,
            'area_id' => $this->area->id,
            'phone' => '01001234567',
            'show_phone' => true,
            'show_whatsapp' => false,
            'values' => [],
            'gallery' => [],
        ];
    }

    public function test_t_c_e4_03_01_admin_sets_restricted_on_category_create_and_edit(): void
    {
        $admin = $this->asAdminWith(['categories.manage']);
        $payload = ['name' => ['ar' => 'سيارات'], 'image' => UploadedFile::fake()->image('c.jpg', 40, 40), 'restricted' => true];

        $id = $admin->postJson('/api/v1/admin/categories', $payload)->assertCreated()->assertJsonPath('data.is_restricted', true)->json('data.id');
        $this->assertTrue(Category::findOrFail($id)->restricted);

        $admin->patchJson("/api/v1/admin/categories/{$id}", ['name' => ['ar' => 'سيارات']])->assertOk()->assertJsonPath('data.is_restricted', true);
        $admin->patchJson("/api/v1/admin/categories/{$id}", ['name' => ['ar' => 'سيارات'], 'restricted' => false])->assertOk()->assertJsonPath('data.is_restricted', false);

        $admin->postJson('/api/v1/admin/categories', ['name' => ['ar' => 'عقارات'], 'image' => UploadedFile::fake()->image('c.jpg', 40, 40)])
            ->assertCreated()->assertJsonPath('data.is_restricted', false);
        $admin->patchJson("/api/v1/admin/categories/{$id}", ['name' => ['ar' => 'سيارات'], 'restricted' => 'x'])->assertStatus(422);

        $this->assertTrue(Category::factory()->create(['restricted' => true])->restricted);
        $leaf = $this->restrictedLeaf();
        $nodes = collect($admin->getJson('/api/v1/admin/categories')->assertOk()->json('data'))->firstWhere('id', $leaf->parent_id);
        $this->assertTrue($nodes['is_restricted']);
        $this->assertTrue($nodes['children'][0]['is_restricted_by_parent']);
        $public = collect($this->getJson('/api/v1/categories')->assertOk()->json('data'))->firstWhere('id', $leaf->parent_id);
        $this->assertTrue($public['children'][0]['is_restricted']);
    }

    public function test_t_c_e4_03_02_free_ad_under_a_restricted_parent_is_refused_with_422(): void
    {
        $leaf = $this->restrictedLeaf();
        $ownRestrictedLeaf = Category::factory()->childOf(Category::factory()->create())->create(['restricted' => true]);

        foreach ([$leaf, $ownRestrictedLeaf] as $category) {
            $this->as($this->user)->postJson('/api/v1/ads', $this->body($category->id))
                ->assertStatus(422)->assertJsonPath('code', 'catalog.category_not_postable');
        }

        $this->assertSame(0, Ad::query()->count());
    }

    public function test_t_c_e4_03_04_replacement_and_move_into_a_package_are_checked(): void
    {
        $open = Category::factory()->childOf(Category::factory()->create())->create();
        $ad = Ad::factory()->live()->create(['user_id' => $this->user->id, 'category_id' => $open->id, 'area_id' => $this->area->id]);

        $this->as($this->user)->postJson("/api/v1/me/ads/{$ad->id}/replace", $this->body($this->restrictedLeaf()->id))
            ->assertStatus(422)->assertJsonPath('code', 'catalog.category_not_postable');
        $this->assertSame(0, $ad->revisions()->count());
    }

    public function test_t_c_e4_03_05_free_renew_and_normal_resubmit_are_not_checked(): void
    {
        $leaf = $this->restrictedLeaf();
        $expired = Ad::factory()->expired()->create([
            'user_id' => $this->user->id, 'category_id' => $leaf->id, 'area_id' => $this->area->id,
            'published_at' => '2026-11-10 12:00:00', 'expires_at' => '2026-11-20 21:59:59',
        ]);
        $rejected = Ad::factory()->rejected()->create(['user_id' => $this->user->id, 'category_id' => $leaf->id, 'area_id' => $this->area->id]);

        $this->as($this->user)->postJson("/api/v1/me/ads/{$expired->id}/renew")->assertOk()->assertJsonPath('data.status', 'live');
        $this->as($this->user)->putJson("/api/v1/me/ads/{$rejected->id}", $this->body($leaf->id))->assertOk();
    }

    public function test_t_c_e4_03_06_existing_ads_stay_live_after_the_category_becomes_restricted(): void
    {
        $leaf = Category::factory()->childOf($main = Category::factory()->create())->create();
        $ad = Ad::factory()->live()->create(['user_id' => $this->user->id, 'category_id' => $leaf->id, 'area_id' => $this->area->id]);

        $this->asAdminWith(['categories.manage'])->patchJson("/api/v1/admin/categories/{$main->id}", ['name' => ['ar' => 'قسم'], 'restricted' => true])->assertOk();

        $this->assertSame('live', $ad->fresh()->status->value);
        $this->as($this->user)->putJson("/api/v1/me/ads/{$ad->id}", $this->body($leaf->id))->assertOk();
    }

    public function test_t_c_e4_03_07_admin_moves_an_ad_into_a_restricted_category(): void
    {
        $ad = Ad::factory()->live()->create(['category_id' => Category::factory()->childOf(Category::factory()->create())->create()->id]);
        $target = $this->restrictedLeaf();

        $this->asAdminWith(['ads.move'])->postJson("/api/v1/admin/ads/{$ad->id}/move", ['category_id' => $target->id])->assertOk();

        $this->assertSame($target->id, $ad->fresh()->category_id);
    }
}
