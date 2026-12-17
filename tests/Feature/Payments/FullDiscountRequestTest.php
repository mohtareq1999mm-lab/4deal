<?php

namespace Tests\Feature\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Payments\Models\Invoice;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Services\PaymentApprovalService;
use Modules\Settings\Settings;
use Modules\Subscriptions\Models\Package;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * E6-06 full-discount requests (D13): TC-E6-06-04 and TC-E6-06-07. The coupon cases (01, 02, 03, 05, 08, 09) come with
 * the coupon on the purchase request.
 */
class FullDiscountRequestTest extends TestCase
{
    use RefreshDatabase;

    private const METHOD_ID = '11111111-1111-4111-8111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        $this->artisan('permissions:sync')->assertSuccessful();
        app(Settings::class)->set('payment_methods', [
            ['id' => self::METHOD_ID, 'type' => 'manual', 'name' => ['ar' => 'فودافون كاش', 'en' => 'Vodafone Cash'], 'instructions' => ['ar' => 'حوّل', 'en' => 'Transfer'], 'account_number' => '01000000000', 'enabled' => true],
        ]);
    }

    private function actingAsUser(User $user): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($user));
    }

    public function test_t_c_e6_06_04_non_zero_request_without_method_or_proof_gets_422(): void
    {
        $user = User::factory()->create(['status' => UserStatus::Active]);
        $package = Package::factory()->create(['price' => 300]);
        $proof = UploadedFile::fake()->image('proof.png', 100, 100);

        foreach ([['proof' => $proof], ['method_id' => self::METHOD_ID], []] as $missingOne) {
            $this->actingAsUser($user)->post('/api/v1/me/payment-requests', ['package_id' => $package->id] + $missingOne, ['Accept' => 'application/json'])
                ->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        }

        $this->assertSame(0, PaymentRequest::count());
    }

    public function test_t_c_e6_06_07_request_and_invoice_views_return_method_null(): void
    {
        Queue::fake();
        $user = User::factory()->create(['status' => UserStatus::Active]);
        $request = PaymentRequest::factory()->for($user)->create(['method_id' => null, 'method' => null, 'proof_path' => null]);
        $request->update(['discount' => $request->price, 'total' => 0]);

        $this->actingAsUser($user)->getJson("/api/v1/me/payment-requests/$request->id")->assertOk()->assertJsonPath('data.method', null);
        $this->actingAsAdmin()->getJson("/api/v1/admin/payment-requests/$request->id")->assertOk()->assertJsonPath('data.method', null);
        $this->actingAsAdmin()->getJson('/api/v1/admin/payment-requests')->assertOk()->assertJsonPath('data.0.method', null);

        app(PaymentApprovalService::class)->approve(Admin::factory()->create(), $request->id);
        $invoice = Invoice::where('payment_request_id', $request->id)->sole();
        $this->assertNull($invoice->method_name);

        $this->actingAsUser($user)->getJson("/api/v1/me/invoices/$invoice->id")->assertOk()
            ->assertJsonPath('data.method', null)->assertJsonPath('data.total', 0);
    }

    private function actingAsAdmin(): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions(['payments.view']);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }
}
