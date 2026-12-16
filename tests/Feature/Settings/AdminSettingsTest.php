<?php

namespace Tests\Feature\Settings;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Settings\Mail\PaymentMethodsChangedMail;
use Modules\Settings\Settings;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
    }

    private function actingAsAdmin(Admin $admin): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions): Admin
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);

        return Admin::factory()->create()->assignRole($role);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function paymentMethod(array $overrides = []): array
    {
        return $overrides + [
            'id' => '7d4f3c0e-6f0a-4a57-9a41-2b7a3a1c9e10',
            'type' => 'manual',
            'name' => ['ar' => 'فودافون كاش', 'en' => 'Vodafone Cash'],
            'instructions' => ['ar' => 'حوّل المبلغ', 'en' => 'Transfer the amount'],
            'account_number' => '01000000000',
            'enabled' => true,
        ];
    }

    public function test_t_c_e1_06_05_settings_permissions_are_separate(): void
    {
        $viewer = $this->adminWith(['settings.view']);
        $updater = $this->adminWith(['settings.update']);
        $payer = $this->adminWith(['settings.update_payment_methods']);
        $payments = [$this->paymentMethod()];

        $this->actingAsAdmin($viewer)->getJson('/api/v1/admin/settings')->assertOk()->assertJsonFragment(['key' => 'top_of_category_hours']);
        $this->actingAsAdmin($updater)->getJson('/api/v1/admin/settings')->assertForbidden();
        $this->actingAsAdmin($viewer)->putJson('/api/v1/admin/settings/top_of_category_hours', ['value' => 30])->assertForbidden();
        $this->actingAsAdmin($updater)->putJson('/api/v1/admin/settings/top_of_category_hours', ['value' => 30])->assertOk();
        $this->actingAsAdmin($updater)->putJson('/api/v1/admin/settings/payment_methods', ['value' => $payments])
            ->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
        $this->actingAsAdmin($payer)->putJson('/api/v1/admin/settings/payment_methods', ['value' => $payments])->assertOk();
        $this->actingAsAdmin($payer)->putJson('/api/v1/admin/settings/top_of_category_hours', ['value' => 31])->assertForbidden();
    }

    public function test_the_settings_and_legal_permissions_exist_and_the_old_one_is_gone(): void
    {
        foreach (['settings.view', 'settings.update', 'settings.update_payment_methods', 'legal.edit', 'legal.publish'] as $name) {
            $this->assertDatabaseHas('permissions', ['name' => $name, 'guard_name' => 'admin']);
        }

        $this->assertDatabaseMissing('permissions', ['name' => 'settings.manage']);
    }

    public function test_t_c_e1_06_02_value_outside_limits_is_refused(): void
    {
        $admin = $this->adminWith(['settings.update']);

        foreach ([0, 721] as $bad) {
            $this->actingAsAdmin($admin)->putJson('/api/v1/admin/settings/top_of_category_hours', ['value' => $bad])
                ->assertStatus(422)->assertJsonPath('code', 'settings.out_of_limits');
        }

        $this->actingAsAdmin($admin)->putJson('/api/v1/admin/settings/max_video_size_mb', ['value' => 4])
            ->assertStatus(422)->assertJsonPath('code', 'settings.out_of_limits');
        $this->actingAsAdmin($admin)->putJson('/api/v1/admin/settings/top_of_category_hours', ['value' => 'abc'])
            ->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->actingAsAdmin($admin)->putJson('/api/v1/admin/settings/nope', ['value' => 1])
            ->assertStatus(422)->assertJsonPath('code', 'settings.unknown_key');

        $this->assertSame(24, app(Settings::class)->get('top_of_category_hours'));
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_t_c_e1_06_03_every_change_is_audited_with_old_and_new_values(): void
    {
        $admin = $this->adminWith(['settings.update']);

        $this->actingAsAdmin($admin)->putJson('/api/v1/admin/settings/max_image_size_mb', ['value' => 8])->assertOk();

        $entry = AuditEntry::where('event', 'setting.changed')->where('actor_id', $admin->id)->firstOrFail();
        $properties = $entry->properties->all();
        $this->assertContains(5, $properties['old']);
        $this->assertContains(8, $properties['new']);
    }

    public function test_t_c_e1_06_03_payment_method_details_are_shown_only_with_the_payment_permission(): void
    {
        $payments = [$this->paymentMethod()];
        $payer = $this->adminWith(['settings.view', 'settings.update_payment_methods']);
        $viewer = $this->adminWith(['settings.view']);
        $this->actingAsAdmin($payer)->putJson('/api/v1/admin/settings/payment_methods', ['value' => $payments])->assertOk();

        $seenBy = fn (Admin $admin): array => collect($this->actingAsAdmin($admin)->getJson('/api/v1/admin/settings')->assertOk()->json('data'))
            ->firstWhere('key', 'payment_methods');

        $this->assertEquals($payments, $seenBy($payer)['value']);
        $this->assertNull($seenBy($viewer)['value']);
        $this->assertStringNotContainsString('01000000000', $this->actingAsAdmin($viewer)->getJson('/api/v1/admin/settings')->getContent());
    }

    public function test_t_c_e1_06_04_payment_change_alerts_all_super_admins(): void
    {
        Mail::fake();
        $superA = Admin::factory()->create()->assignRole('super-admin');
        $superB = Admin::factory()->create()->assignRole('super-admin');
        $other = $this->adminWith(['settings.update_payment_methods']);

        $this->actingAsAdmin($other)->putJson('/api/v1/admin/settings/payment_methods', [
            'value' => [$this->paymentMethod(['account_number' => 'user@instapay'])],
        ])->assertOk();

        foreach ([$superA, $superB] as $super) {
            Mail::assertQueued(PaymentMethodsChangedMail::class, fn ($m) => $m->hasTo($super->email) && $m->queue === 'default');
        }
        Mail::assertQueued(PaymentMethodsChangedMail::class, 2);

        $this->assertTrue(AuditEntry::where('event', 'setting.changed')->exists());
    }

    public function test_other_settings_do_not_send_payment_alert(): void
    {
        Mail::fake();
        Admin::factory()->create()->assignRole('super-admin');

        $this->actingAsAdmin($this->adminWith(['settings.update']))->putJson('/api/v1/admin/settings/top_of_category_hours', ['value' => 10])->assertOk();

        Mail::assertNothingQueued();
    }

    public function test_t_c_e1_06_07_svg_upload_is_refused_and_png_jpg_accepted(): void
    {
        Storage::fake('private');
        $admin = $this->adminWith(['settings.update']);
        $svgMarkup = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        $svg = UploadedFile::fake()->createWithContent('sig.svg', $svgMarkup);
        file_put_contents($disguised = tempnam(sys_get_temp_dir(), 'sig'), $svgMarkup);
        $fakeSvg = new UploadedFile($disguised, 'sig.png', 'image/png', null, true); // SVG renamed to .png
        $big = UploadedFile::fake()->image('sig.png')->size(3000);

        foreach ([$svg, $fakeSvg, $big] as $file) {
            $this->actingAsAdmin($admin)->post('/api/v1/admin/settings/invoice-signature', ['image' => $file], ['Accept' => 'application/json'])
                ->assertStatus(422)->assertJsonPath('code', 'settings.invalid_image');
        }

        $this->assertNull(app(Settings::class)->get('invoice_signature'));

        foreach (['sig.png', 'sig.jpg'] as $name) {
            $this->actingAsAdmin($admin)->post('/api/v1/admin/settings/invoice-signature', ['image' => UploadedFile::fake()->image($name, 100, 40)], ['Accept' => 'application/json'])
                ->assertOk();
        }

        Storage::disk('private')->assertExists(app(Settings::class)->get('invoice_signature'));
        $this->assertSame(2, AuditEntry::where('event', 'setting.changed')->count());
    }

    public function test_a_failed_signature_write_is_a_server_error_and_stores_no_setting(): void
    {
        Storage::fake('private');
        $disk = Mockery::mock(Storage::disk('private'))->makePartial();
        $disk->shouldReceive('putFileAs')->andReturn(false);
        Storage::set('private', $disk);

        $this->actingAsAdmin($this->adminWith(['settings.update']))
            ->post('/api/v1/admin/settings/invoice-signature', ['image' => UploadedFile::fake()->image('sig.png', 100, 40)], ['Accept' => 'application/json'])
            ->assertStatus(500)->assertJsonPath('code', 'server.error');

        $this->assertNull(app(Settings::class)->get('invoice_signature'));
        $this->assertSame(0, AuditEntry::where('event', 'setting.changed')->count());
    }

    public function test_changed_value_changes_web_behavior_without_restart(): void
    {
        $admin = $this->adminWith(['settings.update']);
        $this->getJson('/api/v1/settings/public')->assertJsonPath('data.default_max_images_per_ad', 4);

        $this->actingAsAdmin($admin)->putJson('/api/v1/admin/settings/default_max_images_per_ad', ['value' => 20])->assertOk();

        $this->getJson('/api/v1/settings/public')->assertJsonPath('data.default_max_images_per_ad', 20);
    }

    public function test_kill_switch_and_string_settings_can_be_changed(): void
    {
        $admin = $this->adminWith(['settings.update']);

        $this->actingAsAdmin($admin)->putJson('/api/v1/admin/settings/google_sign_in_enabled', ['value' => false])->assertOk();
        $this->actingAsAdmin($admin)->putJson('/api/v1/admin/settings/support_email', ['value' => 'help@4deal.test'])->assertOk();
        $this->actingAsAdmin($admin)->putJson('/api/v1/admin/settings/support_email', ['value' => 'not-an-email'])->assertStatus(422);

        $this->getJson('/api/v1/settings/public')
            ->assertJsonPath('data.google_sign_in_enabled', false)
            ->assertJsonPath('data.support_email', 'help@4deal.test');
    }
}
