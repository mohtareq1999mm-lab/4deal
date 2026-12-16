<?php

namespace Tests\Feature\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Settings\Mail\PaymentMethodsChangedMail;
use Modules\Settings\Settings;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E5-01-01 to 07: payment methods in the `payment_methods` setting and the signed-in list (TC-E5-01-08 is in the payment request ticket).
 */
class PaymentMethodsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
    }

    private function actingAsPayer(): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions(['settings.view', 'settings.update_payment_methods']);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser(Admin::factory()->create()->assignRole($role)));
    }

    private function actingAsUser(): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser(User::factory()->create(['status' => UserStatus::Active])));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function method(array $overrides = []): array
    {
        return $overrides + [
            'type' => 'manual',
            'name' => ['ar' => 'فودافون كاش', 'en' => 'Vodafone Cash'],
            'instructions' => ['ar' => 'حوّل المبلغ ثم ارفع الإيصال', 'en' => 'Transfer, then upload the receipt'],
            'account_number' => '01000000000',
            'enabled' => true,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $methods
     */
    private function save(array $methods): TestResponse
    {
        return $this->actingAsPayer()->putJson('/api/v1/admin/settings/payment_methods', ['value' => $methods]);
    }

    public function test_t_c_e5_01_01_admin_saves_methods_in_the_new_shape_with_stable_ids(): void
    {
        $saved = $this->save([$this->method(), $this->method(['name' => ['ar' => 'انستاباي'], 'enabled' => false])])
            ->assertOk()->json('data.value');

        $this->assertCount(2, $saved);
        $this->assertTrue(Str::isUuid($saved[0]['id']));
        $this->assertNotSame($saved[0]['id'], $saved[1]['id']);
        $this->assertSame('01000000000', $saved[0]['account_number']);
        $this->assertSame('manual', $saved[1]['type']);

        $saved[0]['account_number'] = '01111111111';
        $again = $this->save($saved)->assertOk()->json('data.value');

        $this->assertSame([$saved[0]['id'], $saved[1]['id']], [$again[0]['id'], $again[1]['id']]);
        $this->assertSame('01111111111', $again[0]['account_number']);
        $this->assertEquals($again, app(Settings::class)->get('payment_methods'));
    }

    public function test_t_c_e5_01_02_method_change_is_audited_and_alerts_super_admins(): void
    {
        Mail::fake();
        Admin::factory()->create()->assignRole('super-admin');

        $this->save([$this->method()])->assertOk();

        $this->assertTrue(AuditEntry::where('event', 'setting.changed')->exists());
        Mail::assertQueued(PaymentMethodsChangedMail::class, 1);
    }

    public function test_t_c_e5_01_03_type_other_than_manual_is_refused(): void
    {
        $this->save([$this->method(['type' => 'card'])])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->save([$this->method(['name' => ['en' => 'No Arabic']])])->assertStatus(422);

        $this->assertSame([], app(Settings::class)->get('payment_methods'));
    }

    public function test_t_c_e5_01_04_disabled_method_is_not_offered(): void
    {
        $this->save([$this->method(), $this->method(['name' => ['ar' => 'معطل', 'en' => 'Off'], 'enabled' => false])])->assertOk();

        $names = collect($this->actingAsUser()->getJson('/api/v1/payment-methods', ['Accept-Language' => 'ar'])->assertOk()->json('data'))->pluck('name');

        $this->assertSame(['فودافون كاش'], $names->all());
    }

    public function test_t_c_e5_01_05_changed_account_number_shows_at_once(): void
    {
        $saved = $this->save([$this->method()])->json('data.value');
        $this->actingAsUser()->getJson('/api/v1/payment-methods')->assertJsonPath('data.0.account_number', '01000000000');

        $saved[0]['account_number'] = '01222222222';
        $this->save($saved)->assertOk();

        $this->actingAsUser()->getJson('/api/v1/payment-methods')
            ->assertJsonPath('data.0.account_number', '01222222222')
            ->assertJsonPath('data.0.id', $saved[0]['id']);
    }

    public function test_t_c_e5_01_06_method_list_uses_the_reader_language(): void
    {
        $this->save([$this->method(), $this->method(['name' => ['ar' => 'عربي فقط'], 'instructions' => ['ar' => 'تعليمات']])])->assertOk();

        $english = $this->actingAsUser()->getJson('/api/v1/payment-methods', ['Accept-Language' => 'en'])->assertOk();
        $english->assertJsonPath('data.0.name', 'Vodafone Cash')->assertJsonPath('data.0.instructions', 'Transfer, then upload the receipt');
        $english->assertJsonPath('data.1.name', 'عربي فقط');

        $this->actingAsUser()->getJson('/api/v1/payment-methods', ['Accept-Language' => 'ar'])
            ->assertJsonPath('data.0.name', 'فودافون كاش')->assertJsonPath('data.0.type', 'manual');
    }

    public function test_t_c_e5_01_07_visitor_gets_401_on_method_list(): void
    {
        $this->getJson('/api/v1/payment-methods')->assertUnauthorized();
    }
}
