<?php

namespace Tests\Feature\Subscriptions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Models\Category;
use Modules\Subscriptions\Models\Package;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PackagesEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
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
        return $this->actingAsAdminWith(['packages.manage']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function body(array $overrides = []): array
    {
        return $overrides + ['name' => ['ar' => 'باقة ذهبية', 'en' => 'Gold'], 'price' => 500, 'ads_count' => 20, 'period_days' => 30];
    }

    public function test_t_c_e4_01_01_admin_creates_a_package_with_arabic_name_price_ads_and_period(): void
    {
        $category = Category::factory()->create();

        $id = $this->manager()->postJson('/api/v1/admin/packages', $this->body([
            'home_page_slots' => 3,
            'top_of_category' => true,
            'related_ads' => true,
            'unlocked_category_ids' => [$category->id],
            'max_images_per_ad' => 8,
            'max_videos_per_ad' => 0,
            'ad_limits' => [['ad_number' => 1, 'max_images_per_ad' => 10, 'max_videos_per_ad' => null]],
        ]))
            ->assertCreated()
            ->assertJsonPath('data.name', ['ar' => 'باقة ذهبية', 'en' => 'Gold'])
            ->assertJsonPath('data.is_on_sale', true)
            ->assertJsonPath('data.unlocked_category_ids', [$category->id])
            ->json('data.id');

        $package = Package::findOrFail($id);
        $this->assertSame([500, 20, 30, 3, true, true], [$package->price, $package->ads_count, $package->period_days, $package->home_page_slots, $package->top_of_category, $package->related_ads]);
        $this->assertEquals([['ad_number' => 1, 'max_images_per_ad' => 10, 'max_videos_per_ad' => null]], $package->ad_limits);

        $this->manager()->postJson('/api/v1/admin/packages', $this->body(['name' => ['ar' => 'باقة بسيطة']]))
            ->assertCreated()->assertJsonPath('data.name.en', null)->assertJsonPath('data.ad_limits', []);
        $this->manager()->postJson('/api/v1/admin/packages', $this->body(['name' => ['en' => 'Gold']]))
            ->assertStatus(422)->assertJsonPath('code', 'validation.arabic_required');
    }

    public function test_t_c_e4_01_02_price_ads_count_and_period_below_one_are_refused(): void
    {
        $admin = $this->manager();

        foreach (['price', 'ads_count', 'period_days'] as $field) {
            $admin->postJson('/api/v1/admin/packages', $this->body([$field => 0]))
                ->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors([$field], 'errors');
        }

        $category = Category::factory()->create();
        $package = Package::factory()->create();

        foreach ([
            ['max_images_per_ad' => 11],
            ['max_videos_per_ad' => -1],
            ['unlocked_category_ids' => [$category->id + 999]],
            ['home_page_slots' => 21],
            ['ad_limits' => [['ad_number' => 21]]],
            ['ad_limits' => [['ad_number' => 1], ['ad_number' => 1]]],
            ['ad_limits' => [['ad_number' => 1, 'max_images_per_ad' => 11]]],
        ] as $bad) {
            $admin->postJson('/api/v1/admin/packages', $this->body($bad))->assertStatus(422)->assertJsonPath('code', 'validation.failed');
            $admin->putJson("/api/v1/admin/packages/$package->id", $this->body($bad))->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        }

        $admin->putJson("/api/v1/admin/packages/$package->id", $this->body(['price' => 0]))->assertStatus(422);
        $this->assertSame(1, Package::count());
    }

    public function test_t_c_e4_01_03_packages_list_never_contains_a_free_package(): void
    {
        $this->assertSame([], $this->getJson('/api/v1/packages')->assertOk()->json('data'));

        Package::factory()->create(['price' => 1]);

        $prices = collect($this->getJson('/api/v1/packages')->assertOk()->json('data'))->pluck('price');
        $this->assertTrue($prices->every(fn (int $price) => $price >= 1));
        $this->manager()->postJson('/api/v1/admin/packages', $this->body(['price' => 0]))->assertStatus(422);
    }

    public function test_t_c_e4_01_05_stopped_package_is_hidden_from_the_public_list_and_can_be_put_on_sale_again(): void
    {
        $package = Package::factory()->create();
        $admin = $this->manager();

        $admin->postJson("/api/v1/admin/packages/$package->id/stop-selling")->assertOk()->assertJsonPath('data.is_on_sale', false);
        $this->assertSame([], $this->getJson('/api/v1/packages')->json('data'));
        $admin->getJson('/api/v1/admin/packages')->assertOk()->assertJsonPath('data.0.id', $package->id)->assertJsonPath('data.0.is_on_sale', false);

        $admin->postJson("/api/v1/admin/packages/$package->id/put-on-sale")->assertOk()->assertJsonPath('data.is_on_sale', true);
        $this->assertSame([$package->id], collect($this->getJson('/api/v1/packages')->json('data'))->pluck('id')->all());
    }

    public function test_t_c_e4_01_06_package_cannot_be_deleted(): void
    {
        $package = Package::factory()->create();

        $this->manager()->deleteJson("/api/v1/admin/packages/$package->id")->assertStatus(405);
        $this->assertDatabaseHas('packages', ['id' => $package->id]);
    }

    public function test_t_c_e4_01_07_public_list_shows_packages_on_sale_ordered_by_price_then_id(): void
    {
        $dear = Package::factory()->create(['price' => 900]);
        $cheapFirst = Package::factory()->create(['price' => 100]);
        $cheapSecond = Package::factory()->create(['price' => 100]);
        Package::factory()->stopped()->create(['price' => 50]);

        $response = $this->withHeader('Accept-Language', 'en')->getJson('/api/v1/packages')->assertOk();

        $this->assertSame([$cheapFirst->id, $cheapSecond->id, $dear->id], collect($response->json('data'))->pluck('id')->all());
        $response->assertJsonStructure(['data' => [['id', 'name', 'price', 'ads_count', 'period_days', 'home_page_slots', 'top_of_category', 'related_ads', 'unlocked_category_ids', 'max_images_per_ad', 'max_videos_per_ad', 'ad_limits']]]);
        $response->assertJsonPath('data.0.name', $cheapFirst->getTranslation('name', 'en'));
        $this->withHeader('Accept-Language', 'ar')->getJson('/api/v1/packages')->assertJsonPath('data.0.name', $cheapFirst->getTranslation('name', 'ar'));
    }

    public function test_t_c_e4_01_08_admin_without_packages_manage_gets_403(): void
    {
        $package = Package::factory()->create();
        $admin = $this->actingAsAdminWith(['categories.manage']);

        $admin->getJson('/api/v1/admin/packages')->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
        $admin->postJson('/api/v1/admin/packages', $this->body())->assertForbidden();
        $admin->putJson("/api/v1/admin/packages/$package->id", $this->body())->assertForbidden();
        $admin->postJson("/api/v1/admin/packages/$package->id/stop-selling")->assertForbidden();
        $admin->postJson("/api/v1/admin/packages/$package->id/put-on-sale")->assertForbidden();
        $this->assertSame(1, Package::count());
    }

    public function test_t_c_e4_01_09_create_edit_and_stop_selling_are_audited(): void
    {
        $admin = $this->manager();

        $id = $admin->postJson('/api/v1/admin/packages', $this->body())->assertCreated()->json('data.id');
        $admin->putJson("/api/v1/admin/packages/$id", $this->body(['price' => 650]))->assertOk()->assertJsonPath('data.price', 650);
        $admin->postJson("/api/v1/admin/packages/$id/stop-selling")->assertOk();
        $admin->postJson("/api/v1/admin/packages/$id/stop-selling")->assertOk();

        foreach (['package.created', 'package.updated', 'package.stopped'] as $event) {
            $this->assertSame(1, AuditEntry::where('event', $event)->count(), $event);
        }

        $edit = AuditEntry::where('event', 'package.updated')->firstOrFail();
        $this->assertEquals(['السعر' => 500], $edit->properties['old']);
        $this->assertEquals(['السعر' => 650], $edit->properties['new']);
    }
}
