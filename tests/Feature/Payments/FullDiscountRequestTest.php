<?php

namespace Tests\Feature\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Coupons\Enums\CouponUseState;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponBatch;
use Modules\Coupons\Models\CouponUse;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Payments\Jobs\ProcessInvoiceDocument;
use Modules\Payments\Models\Invoice;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Notifications\PaymentConfirmedNotification;
use Modules\Payments\Services\InvoiceDocumentService;
use Modules\Payments\Services\PaymentApprovalService;
use Modules\Payments\Services\PaymentReviewService;
use Modules\Payments\Support\InvoicePdfRenderer;
use Modules\Settings\Settings;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * E6-06 full-discount requests (D13). TC-E6-06-06 (the PDF without a method row) is an Integration test.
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

    private function user(): User
    {
        return User::factory()->create(['status' => UserStatus::Active]);
    }

    private function freeCoupon(Package $package): Coupon
    {
        return Coupon::factory()
            ->for(CouponBatch::factory()->state(['package_ids' => [$package->id], 'discount_type' => 'percent', 'discount_value' => 100]), 'batch')
            ->create();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function submitFree(User $user, Package $package, array $extra = []): TestResponse
    {
        return $this->actingAsUser($user)->post('/api/v1/me/payment-requests', ['package_id' => $package->id, 'coupon_code' => $this->freeCoupon($package)->code] + $extra, ['Accept' => 'application/json']);
    }

    /**
     * @return array{User, Package, int}
     */
    private function freeRequest(): array
    {
        $user = $this->user();
        $package = Package::factory()->create(['price' => 300]);
        $id = $this->submitFree($user, $package)->assertCreated()->json('data.id');

        return [$user, $package, $id];
    }

    public function test_t_c_e6_06_01_zero_total_request_needs_no_proof_and_no_method(): void
    {
        Queue::fake();
        $package = Package::factory()->create(['price' => 300]);

        $this->submitFree($this->user(), $package)->assertCreated()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.price', 300)->assertJsonPath('data.discount', 300)
            ->assertJsonPath('data.total', 0)->assertJsonPath('data.method', null);

        $request = PaymentRequest::sole();
        $this->assertNull($request->method_id);
        $this->assertNull($request->proof_path);
        $this->assertSame(CouponUseState::Reserved, CouponUse::sole()->state);
    }

    public function test_t_c_e6_06_02_proof_sent_with_a_zero_total_gets_422(): void
    {
        $package = Package::factory()->create(['price' => 300]);

        foreach ([[], ['method_id' => self::METHOD_ID]] as $extra) {
            $this->submitFree($this->user(), $package, $extra + ['proof' => UploadedFile::fake()->image('proof.png', 100, 100)])
                ->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors('proof');
        }

        $this->assertSame(0, PaymentRequest::count());
        $this->assertSame(0, CouponUse::count());
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_t_c_e6_06_03_method_sent_with_a_zero_total_gets_422(): void
    {
        $package = Package::factory()->create(['price' => 300]);

        $this->submitFree($this->user(), $package, ['method_id' => self::METHOD_ID])->assertStatus(422)
            ->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors('method_id');

        $this->assertSame(0, PaymentRequest::count());
        $this->assertSame(0, CouponUse::count());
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

    public function test_t_c_e6_06_05_approval_gives_subscription_and_numbered_invoice_with_total_0(): void
    {
        Queue::fake();
        [$user, , $id] = $this->freeRequest();

        app(PaymentApprovalService::class)->approve(Admin::factory()->create(), $id);

        $invoice = Invoice::sole();
        $this->assertMatchesRegularExpression('/^INV-\d{4}-\d{6}$/', $invoice->number);
        $this->assertSame(300, $invoice->price);
        $this->assertSame(300, $invoice->discount);
        $this->assertSame(0, $invoice->total);
        $this->assertNull($invoice->method_name);
        $this->assertSame($user->id, Subscription::sole()->user_id);
        $this->assertSame(CouponUseState::Confirmed, CouponUse::sole()->state);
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

    public function test_t_c_e6_06_08_payment_confirmed_notification_and_mail_show_total_0(): void
    {
        Queue::fake();
        [$user, , $id] = $this->freeRequest();
        app(PaymentApprovalService::class)->approve(Admin::factory()->create(), $id);
        $this->mock(InvoicePdfRenderer::class)->shouldReceive('render')->andReturn('%PDF-test');
        Notification::fake();

        (new ProcessInvoiceDocument(Invoice::sole()->id))->handle(app(InvoiceDocumentService::class));

        Notification::assertSentTo($user, PaymentConfirmedNotification::class, fn (PaymentConfirmedNotification $notification): bool => $notification->total === 0
            && $notification->toArray($user)['params']['total'] === 0
            && str_contains($notification->toMail($user)->render(), '0'));
    }

    public function test_t_c_e6_06_09_rejecting_or_cancelling_a_zero_total_request_releases_the_use(): void
    {
        [$user, , $id] = $this->freeRequest();
        $this->actingAsUser($user)->postJson("/api/v1/me/payment-requests/$id/cancel")->assertOk();
        $this->assertSame(CouponUseState::Released, CouponUse::sole()->state);

        CouponUse::query()->delete();
        [, , $second] = $this->freeRequest();
        app(PaymentReviewService::class)->reject(Admin::factory()->create(), $second, 'no');
        $this->assertSame(CouponUseState::Released, CouponUse::sole()->state);
    }

    public function test_proof_endpoints_return_404_and_proof_url_null_when_the_request_has_no_proof(): void
    {
        [$user, , $id] = $this->freeRequest();

        $this->actingAsUser($user)->get("/api/v1/me/payment-requests/$id/proof")->assertNotFound();
        $admin = $this->actingAsAdmin();
        $admin->get("/api/v1/admin/payment-requests/$id/proof")->assertNotFound();
        $admin->getJson("/api/v1/admin/payment-requests/$id")->assertOk()->assertJsonPath('data.proof_url', null);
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
