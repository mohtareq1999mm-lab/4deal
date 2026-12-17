<?php

namespace Tests\Feature\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Coupons\Enums\CouponUseState;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponBatch;
use Modules\Coupons\Models\CouponUse;
use Modules\Coupons\Models\Partner;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Payments\Models\Invoice;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Services\PaymentApprovalService;
use Modules\Payments\Services\PaymentReviewService;
use Modules\Payments\Support\InvoicePdfRenderer;
use Modules\Settings\Settings;
use Modules\Subscriptions\Models\Package;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * E6-03 (TC-E6-03-01 to 05, 07 to 13) and the Feature cases of E6-04 (TC-E6-04-03 to 06): the coupon on the purchase
 * request and on the check preview. TC-E6-03-06 is a Unit test; TC-E6-04-01, 02 and 08 are Integration tests.
 */
class CouponPurchaseTest extends TestCase
{
    use RefreshDatabase;

    private const METHOD_ID = '11111111-1111-4111-8111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        Queue::fake();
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

    private function actingAsAdmin(): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions(['payments.view']);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    private function user(): User
    {
        return User::factory()->create(['status' => UserStatus::Active]);
    }

    /**
     * @param  array<string, mixed>  $batch
     * @param  array<string, mixed>  $coupon
     */
    private function coupon(Package $package, array $batch = [], array $coupon = []): Coupon
    {
        return Coupon::factory()
            ->for(CouponBatch::factory()->state($batch + ['package_ids' => [$package->id]]), 'batch')
            ->create($coupon);
    }

    private function submit(User $user, Package $package, ?string $code): TestResponse
    {
        return $this->actingAsUser($user)->post('/api/v1/me/payment-requests', [
            'package_id' => $package->id,
            'method_id' => self::METHOD_ID,
            'proof' => UploadedFile::fake()->image('proof.png', 100, 100),
        ] + ($code === null ? [] : ['coupon_code' => $code]), ['Accept' => 'application/json']);
    }

    private function check(User $user, Package $package, string $code): TestResponse
    {
        return $this->actingAsUser($user)->postJson('/api/v1/me/coupons/check', ['package_id' => $package->id, 'coupon_code' => $code]);
    }

    public function test_t_c_e6_01_04_coupons_of_a_hidden_partner_still_work(): void
    {
        $package = Package::factory()->create();
        $partner = Partner::factory()->create(['is_hidden' => true]);
        $coupon = Coupon::factory()->for(CouponBatch::factory()->for($partner)->state(['package_ids' => [$package->id]]), 'batch')->create();

        $this->check($this->user(), $package, $coupon->code)->assertOk();
        $this->submit($this->user(), $package, $coupon->code)->assertCreated();
    }

    public function test_t_c_e6_03_01_coupon_code_ignores_case_and_spaces(): void
    {
        $package = Package::factory()->create(['price' => 300]);
        $coupon = $this->coupon($package, coupon: ['code' => 'ABC123456']);

        $this->check($this->user(), $package, "abc\t123456")->assertOk();
        $this->submit($this->user(), $package, ' abc 123 456 ')->assertCreated()->assertJsonPath('data.coupon_code', 'ABC123456');
        $this->assertSame(1, CouponUse::where('coupon_id', $coupon->id)->count());
    }

    public function test_t_c_e6_03_02_unknown_disabled_or_not_started_code_gets_coupons_invalid(): void
    {
        $package = Package::factory()->create();
        $disabledCoupon = $this->coupon($package, coupon: ['is_disabled' => true]);
        $disabledBatch = $this->coupon($package, ['is_disabled' => true]);
        $future = $this->coupon($package, ['starts_at' => now()->addDay(), 'ends_at' => now()->addMonth()]);

        foreach (['NOPE000000', $disabledCoupon->code, $disabledBatch->code, $future->code] as $code) {
            $this->submit($this->user(), $package, $code)->assertStatus(422)->assertJsonPath('code', 'coupons.invalid');
            $this->check($this->user(), $package, $code)->assertStatus(422)->assertJsonPath('code', 'coupons.invalid');
        }
        $this->assertSame(0, PaymentRequest::count());
    }

    public function test_t_c_e6_03_03_expired_code_gets_coupons_expired(): void
    {
        $package = Package::factory()->create();
        $coupon = $this->coupon($package, ['starts_at' => now()->subMonth(), 'ends_at' => now()->subSecond()]);

        $this->submit($this->user(), $package, $coupon->code)->assertStatus(422)->assertJsonPath('code', 'coupons.expired');
        $this->check($this->user(), $package, $coupon->code)->assertStatus(422)->assertJsonPath('code', 'coupons.expired');
    }

    public function test_t_c_e6_03_04_wrong_package_gets_coupons_wrong_package(): void
    {
        $package = Package::factory()->create();
        $other = Package::factory()->create();
        $coupon = $this->coupon($other);

        $this->submit($this->user(), $package, $coupon->code)->assertStatus(422)->assertJsonPath('code', 'coupons.wrong_package');
        $this->check($this->user(), $package, $coupon->code)->assertStatus(422)->assertJsonPath('code', 'coupons.wrong_package');
    }

    public function test_t_c_e6_03_05_used_up_code_or_second_use_by_the_same_user_gets_coupons_used_up(): void
    {
        $package = Package::factory()->create();
        $single = $this->coupon($package);
        $double = $this->coupon($package, ['uses_per_coupon' => 2]);
        $first = $this->user();
        $second = $this->user();

        $this->submit($first, $package, $single->code)->assertCreated();
        $this->check($second, $package, $single->code)->assertStatus(422)->assertJsonPath('code', 'coupons.used_up');
        $this->submit($second, $package, $single->code)->assertStatus(422)->assertJsonPath('code', 'coupons.used_up');

        // Two uses allowed, but one User holds one use only; a confirmed use counts too.
        $other = Package::factory()->create();
        $third = Package::factory()->create();
        $double->batch->update(['package_ids' => [$other->id, $third->id]]);
        $this->submit($first, $other, $double->code)->assertCreated();
        CouponUse::where('coupon_id', $double->id)->update(['state' => CouponUseState::Confirmed]);
        $this->submit($first, $third, $double->code)->assertStatus(422)->assertJsonPath('code', 'coupons.used_up');
        $this->submit($second, $third, $double->code)->assertCreated();
    }

    public function test_t_c_e6_03_07_request_stores_price_discount_total_and_frozen_coupon(): void
    {
        $package = Package::factory()->create(['price' => 250]);
        $coupon = $this->coupon($package, ['discount_type' => 'percent', 'discount_value' => 10]);
        $user = $this->user();

        $this->submit($user, $package, $coupon->code)->assertCreated()
            ->assertJsonPath('data.price', 250)->assertJsonPath('data.discount', 25)->assertJsonPath('data.total', 225);

        $request = PaymentRequest::sole();
        $this->assertSame($coupon->id, $request->coupon_id);
        $this->assertSame($coupon->code, $request->coupon_code);
        $this->assertSame('percent', $request->coupon_discount_type);
        $this->assertSame(10, $request->coupon_discount_value);

        // A later batch edit never changes the request.
        $coupon->batch->update(['discount_value' => 90]);
        $this->assertSame(10, $request->fresh()->coupon_discount_value);
        $this->assertSame(225, $request->fresh()->total);

        $fixed = Package::factory()->create(['price' => 100]);
        $big = $this->coupon($fixed, ['discount_type' => 'fixed', 'discount_value' => 500]);
        $this->actingAsUser($this->user())->post('/api/v1/me/payment-requests', ['package_id' => $fixed->id, 'coupon_code' => $big->code], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.discount', 100)->assertJsonPath('data.total', 0);

        $plain = $this->submit($this->user(), $package, null)->assertCreated()->assertJsonPath('data.coupon_code', null);
        $this->assertSame(0, $plain->json('data.discount'));
    }

    public function test_t_c_e6_03_08_sixth_wrong_code_in_15_minutes_gets_429(): void
    {
        $package = Package::factory()->create();
        $user = $this->user();

        foreach (range(1, 5) as $attempt) {
            $this->check($user, $package, 'NOPE00000'.$attempt)->assertStatus(422);
        }

        $this->check($user, $package, 'NOPE000006')->assertStatus(429)->assertJsonPath('code', 'auth.too_many_attempts');
        $this->assertGreaterThan(0, $this->check($user, $package, 'NOPE000006')->json('meta.retry_after'));
        // Another user is not locked.
        $this->check($this->user(), $package, 'NOPE000006')->assertStatus(422);

        $this->travel(16)->minutes();
        $this->check($user, $package, 'NOPE000006')->assertStatus(422);
    }

    public function test_t_c_e6_03_09_check_and_submit_share_the_wrong_attempt_counter(): void
    {
        $package = Package::factory()->create();
        $user = $this->user();

        foreach (range(1, 3) as $attempt) {
            $this->check($user, $package, 'NOPE00000'.$attempt)->assertStatus(422);
        }
        foreach (range(4, 5) as $attempt) {
            $this->submit($user, $package, 'NOPE00000'.$attempt)->assertStatus(422);
        }

        $this->check($user, $package, 'NOPE000006')->assertStatus(429);
        $this->submit($user, $package, 'NOPE000006')->assertStatus(429)->assertJsonPath('code', 'auth.too_many_attempts');
        $this->assertSame(0, PaymentRequest::count());
    }

    public function test_t_c_e6_03_10_right_code_does_not_count_as_a_wrong_attempt(): void
    {
        $package = Package::factory()->create();
        $coupon = $this->coupon($package);
        $user = $this->user();

        foreach (range(1, 8) as $ignored) {
            $this->check($user, $package, $coupon->code)->assertOk();
        }
        foreach (range(1, 5) as $attempt) {
            $this->check($user, $package, 'NOPE00000'.$attempt)->assertStatus(422);
        }
        $this->check($user, $package, $coupon->code)->assertStatus(429);
    }

    public function test_t_c_e6_03_11_check_returns_price_discount_total_and_reserves_nothing(): void
    {
        $package = Package::factory()->create(['price' => 250]);
        $coupon = $this->coupon($package, ['discount_type' => 'percent', 'discount_value' => 10]);

        $this->check($this->user(), $package, $coupon->code)->assertOk()
            ->assertJsonPath('data.price', 250)->assertJsonPath('data.discount', 25)->assertJsonPath('data.total', 225);

        $this->assertSame(0, CouponUse::count());
        $this->assertSame(0, PaymentRequest::count());

        $this->actingAsUser($this->user())->postJson('/api/v1/me/coupons/check', ['package_id' => 999999, 'coupon_code' => $coupon->code])->assertStatus(422);
        $this->postJson('/api/v1/me/coupons/check', [])->assertStatus(422);
    }

    public function test_t_c_e6_03_12_user_may_reuse_a_coupon_after_rejection_or_cancel(): void
    {
        $package = Package::factory()->create();
        $coupon = $this->coupon($package, ['uses_per_coupon' => 2]);
        $user = $this->user();
        $second = $this->user();

        $id = $this->submit($user, $package, $coupon->code)->assertCreated()->json('data.id');
        $this->actingAsUser($user)->postJson("/api/v1/me/payment-requests/$id/cancel")->assertOk();
        $this->assertSame(CouponUseState::Released, CouponUse::sole()->state);

        $id = $this->submit($user, $package, $coupon->code)->assertCreated()->json('data.id');
        app(PaymentReviewService::class)->reject(Admin::factory()->create(), $id, 'no');
        $this->assertSame(2, CouponUse::where('state', CouponUseState::Released)->count());

        $this->submit($user, $package, $coupon->code)->assertCreated();
        $this->submit($second, $package, $coupon->code)->assertCreated()->assertJsonPath('data.coupon_code', $coupon->code);
    }

    public function test_t_c_e6_03_13_request_views_and_invoice_show_code_and_discount_without_partner(): void
    {
        $package = Package::factory()->create(['price' => 200]);
        $partner = Partner::factory()->create(['name' => 'Secret Partner Name']);
        $coupon = Coupon::factory()->for(CouponBatch::factory()->for($partner)->state(['package_ids' => [$package->id], 'discount_value' => 50]), 'batch')->create();
        $user = $this->user();
        $id = $this->submit($user, $package, $coupon->code)->assertCreated()->json('data.id');

        $this->actingAsUser($user)->getJson("/api/v1/me/payment-requests/$id")->assertOk()
            ->assertJsonPath('data.coupon_code', $coupon->code)->assertJsonPath('data.discount', 100)->assertJsonPath('data.total', 100);
        $admin = $this->actingAsAdmin();
        $admin->getJson("/api/v1/admin/payment-requests/$id")->assertOk()
            ->assertJsonPath('data.coupon_code', $coupon->code)->assertJsonPath('data.discount', 100);
        $this->assertStringNotContainsString('Secret Partner Name', $admin->getJson("/api/v1/admin/payment-requests/$id")->getContent());

        app(PaymentApprovalService::class)->approve(Admin::factory()->create(), $id);
        $invoice = Invoice::sole();
        $this->assertSame($coupon->code, $invoice->coupon_code);
        $this->assertSame($coupon->id, $invoice->coupon_id);
        $this->assertSame('percent', $invoice->coupon_discount_type);
        $this->assertSame(50, $invoice->coupon_discount_value);

        $response = $this->actingAsUser($user)->getJson("/api/v1/me/invoices/$invoice->id")->assertOk()
            ->assertJsonPath('data.coupon_code', $coupon->code)->assertJsonPath('data.discount', 100);
        $this->assertStringNotContainsString('Secret Partner Name', $response->getContent());
        $html = app(InvoicePdfRenderer::class)->html($invoice);
        $this->assertStringContainsString($coupon->code, $html);
        $this->assertStringNotContainsString('Secret Partner Name', $html);
    }

    public function test_t_c_e6_04_03_approval_confirms_the_use(): void
    {
        $package = Package::factory()->create();
        $coupon = $this->coupon($package);
        $id = $this->submit($this->user(), $package, $coupon->code)->assertCreated()->json('data.id');
        $this->assertSame(CouponUseState::Reserved, CouponUse::sole()->state);

        app(PaymentApprovalService::class)->approve(Admin::factory()->create(), $id);

        $use = CouponUse::sole();
        $this->assertSame(CouponUseState::Confirmed, $use->state);
        $this->assertNotNull($use->confirmed_at);
        $this->assertSame($id, $use->payment_request_id);
    }

    public function test_t_c_e6_04_04_rejection_releases_the_use(): void
    {
        $package = Package::factory()->create();
        $coupon = $this->coupon($package);
        $id = $this->submit($this->user(), $package, $coupon->code)->assertCreated()->json('data.id');

        app(PaymentReviewService::class)->reject(Admin::factory()->create(), $id, 'bad proof');

        $use = CouponUse::sole();
        $this->assertSame(CouponUseState::Released, $use->state);
        $this->assertNotNull($use->released_at);
        $this->check($this->user(), $package, $coupon->code)->assertOk();
    }

    public function test_t_c_e6_04_05_owner_cancel_releases_the_use(): void
    {
        $package = Package::factory()->create();
        $coupon = $this->coupon($package);
        $user = $this->user();
        $id = $this->submit($user, $package, $coupon->code)->assertCreated()->json('data.id');

        $this->actingAsUser($user)->postJson("/api/v1/me/payment-requests/$id/cancel")->assertOk();

        $this->assertSame(CouponUseState::Released, CouponUse::sole()->state);
        $this->assertNotNull(CouponUse::sole()->released_at);
    }

    public function test_t_c_e6_04_06_reserved_use_is_honoured_after_the_batch_ends_or_is_disabled(): void
    {
        $package = Package::factory()->create();
        $ended = $this->coupon($package);
        $disabled = $this->coupon($package);
        $disabledCoupon = $this->coupon($package);
        $ids = [];
        foreach ([$ended, $disabled, $disabledCoupon] as $coupon) {
            $ids[$coupon->id] = $this->submit($this->user(), $package, $coupon->code)->assertCreated()->json('data.id');
        }

        $ended->batch->update(['ends_at' => now()->subHour()]);
        $disabled->batch->update(['is_disabled' => true]);
        $disabledCoupon->update(['is_disabled' => true]);

        // No new use on a disabled batch or coupon, and the reserved uses stay.
        $this->check($this->user(), $package, $disabled->code)->assertStatus(422)->assertJsonPath('code', 'coupons.invalid');
        $this->check($this->user(), $package, $disabledCoupon->code)->assertStatus(422)->assertJsonPath('code', 'coupons.invalid');
        $this->assertSame(3, CouponUse::where('state', CouponUseState::Reserved)->count());

        foreach ($ids as $requestId) {
            app(PaymentApprovalService::class)->approve(Admin::factory()->create(), $requestId);
        }
        $this->assertSame(3, CouponUse::where('state', CouponUseState::Confirmed)->count());
    }
}
