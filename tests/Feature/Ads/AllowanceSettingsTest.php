<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Settings\Database\Seeders\SettingsSeeder;
use Modules\Settings\Settings;
use Modules\Settings\SettingsRegistry;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AllowanceSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
    }

    private function updater(): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions(['settings.update']);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    public function test_t_c_e3_03_01_admin_sets_slots_duration_and_renewal(): void
    {
        $expected = [
            'free_ad_slots' => ['int', 2, 0, 100],
            'free_ad_duration_days' => ['int', 10, 1, 365],
            'free_allowance_renews_monthly' => ['bool', true, null, null],
            'default_max_images_per_ad' => ['int', 4, 1, 30],
            'default_max_videos_per_ad' => ['int', 0, 0, 10],
        ];

        foreach ($expected as $key => [$type, $default, $min, $max]) {
            $definition = SettingsRegistry::find($key);

            $this->assertSame([$type, $default, $min, $max, true], [$definition->type, $definition->default, $definition->min, $definition->max, $definition->public], $key);
            $this->assertSame($default, app(Settings::class)->get($key), $key);
            $this->getJson('/api/v1/settings/public')->assertOk()->assertJsonPath("data.$key", $default);
        }

        $admin = $this->updater();
        $admin->putJson('/api/v1/admin/settings/free_ad_slots', ['value' => 5])->assertOk();
        $admin->putJson('/api/v1/admin/settings/free_ad_duration_days', ['value' => 30])->assertOk();
        $admin->putJson('/api/v1/admin/settings/free_allowance_renews_monthly', ['value' => false])->assertOk();
        $admin->putJson('/api/v1/admin/settings/default_max_videos_per_ad', ['value' => 0])->assertOk();

        $this->getJson('/api/v1/settings/public')->assertOk()
            ->assertJsonPath('data.free_ad_slots', 5)
            ->assertJsonPath('data.free_ad_duration_days', 30)
            ->assertJsonPath('data.free_allowance_renews_monthly', false);

        $admin->putJson('/api/v1/admin/settings/free_ad_slots', ['value' => 101])->assertUnprocessable()->assertJsonPath('code', 'settings.out_of_limits');
        $admin->putJson('/api/v1/admin/settings/free_ad_duration_days', ['value' => 0])->assertUnprocessable()->assertJsonPath('code', 'settings.out_of_limits');
        $admin->putJson('/api/v1/admin/settings/default_max_videos_per_ad', ['value' => 11])->assertUnprocessable()->assertJsonPath('code', 'settings.out_of_limits');
    }

    public function test_the_settings_seeder_stores_the_allowance_defaults_and_keeps_changed_values(): void
    {
        app(Settings::class)->set('free_ad_slots', 7);

        $this->seed(SettingsSeeder::class);

        $this->assertDatabaseHas('settings', ['key' => 'free_ad_duration_days']);
        $this->assertDatabaseHas('settings', ['key' => 'free_allowance_renews_monthly']);
        $this->assertSame(7, app(Settings::class)->get('free_ad_slots'));
        $this->assertSame(10, app(Settings::class)->get('free_ad_duration_days'));
    }

    public function test_every_setting_is_registered_once(): void
    {
        $source = (string) file_get_contents(base_path('modules/Settings/SettingsRegistry.php'));

        foreach (array_keys(SettingsRegistry::all()) as $key) {
            $this->assertSame(1, substr_count($source, "new SettingDefinition('$key'"), "$key is registered more than once.");
        }
    }
}
