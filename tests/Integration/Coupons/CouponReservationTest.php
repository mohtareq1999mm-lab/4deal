<?php

namespace Tests\Integration\Coupons;

use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Coupons\Enums\CouponStatus;
use Modules\Coupons\Enums\CouponUseState;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponBatch;
use Modules\Coupons\Models\CouponUse;
use Modules\Coupons\Repositories\CouponRepository;
use Modules\Coupons\Services\CouponService;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Payments\Enums\PaymentRequestStatus;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Services\PaymentApprovalService;
use Modules\Payments\Services\PaymentReviewService;
use Modules\Subscriptions\Models\Package;
use RuntimeException;
use Tests\TestCase;

/**
 * TC-E6-04-01, 02 and 08 (reserve, count and rollback of coupon uses) and the status order of D12 in SQL and in code.
 */
class CouponReservationTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create(['status' => UserStatus::Active]);
    }

    private function coupon(Package $package, int $uses = 1): Coupon
    {
        return Coupon::factory()->for(CouponBatch::factory()->state(['package_ids' => [$package->id], 'uses_per_coupon' => $uses]), 'batch')->create();
    }

    public function test_t_c_e6_04_01_submit_reserves_a_use_under_a_row_lock(): void
    {
        $package = Package::factory()->create();
        $coupon = $this->coupon($package);
        $user = $this->user();
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $quote = DB::transaction(function () use ($coupon, $user, $package): mixed {
            $quote = app(CouponService::class)->check($user->id, $package->id, $package->price, $coupon->code, lock: true);
            app(CouponService::class)->reserve($quote, $user->id, 123);

            return $quote;
        });

        $this->assertSame($coupon->id, $quote->couponId);
        $lockIndex = collect($queries)->search(fn (string $sql): bool => str_contains($sql, 'from `coupons`') && str_ends_with($sql, 'for update'));
        $insertIndex = collect($queries)->search(fn (string $sql): bool => str_starts_with($sql, 'insert into `coupon_uses`'));
        $this->assertNotFalse($lockIndex);
        $this->assertNotFalse($insertIndex);
        $this->assertLessThan($insertIndex, $lockIndex);
        $this->assertTrue(collect($queries)->contains(fn (string $sql): bool => str_contains($sql, 'from `coupon_uses`') && str_ends_with($sql, 'for update')));

        $use = CouponUse::sole();
        $this->assertSame(CouponUseState::Reserved, $use->state);
        $this->assertSame([$coupon->id, $user->id, 123], [$use->coupon_id, $use->user_id, $use->payment_request_id]);
        $this->assertNotNull($use->reserved_at);
    }

    public function test_t_c_e6_04_02_reserved_uses_count_against_the_limit(): void
    {
        $package = Package::factory()->create();
        $coupon = $this->coupon($package, uses: 2);
        $coupons = app(CouponService::class);
        [$first, $second, $third] = [$this->user(), $this->user(), $this->user()];

        foreach ([$first, $second] as $number => $user) {
            DB::transaction(fn () => $coupons->reserve($coupons->check($user->id, $package->id, $package->price, $coupon->code, lock: true), $user->id, 100 + $number));
        }

        $this->assertSame(2, app(CouponRepository::class)->heldUseCount($coupon));
        try {
            $coupons->check($third->id, $package->id, $package->price, $coupon->code);
            $this->fail('A third use must be refused.');
        } catch (ApiException $exception) {
            $this->assertSame('coupons.used_up', $exception->errorCode->value);
        }

        $coupons->release(100);
        $this->assertSame(1, app(CouponRepository::class)->heldUseCount($coupon));
        $this->assertSame(10, $coupons->check($third->id, $package->id, 100, $coupon->code)->discount);
    }

    public function test_t_c_e6_04_08_failed_approval_or_rejection_leaves_the_use_unchanged(): void
    {
        Queue::fake();
        $package = Package::factory()->create();
        $coupon = $this->coupon($package);
        $user = $this->user();
        $request = PaymentRequest::factory()->create(['user_id' => $user->id, 'package_id' => $package->id]);
        DB::transaction(fn () => app(CouponService::class)->reserve(
            app(CouponService::class)->check($user->id, $package->id, $package->price, $coupon->code, lock: true),
            $user->id,
            $request->id,
        ));

        $this->mock(AuditLogger::class, fn ($mock) => $mock->shouldReceive('log')->andThrow(new RuntimeException('audit down')));

        foreach ([
            fn () => app(PaymentApprovalService::class)->approve(Admin::factory()->create(), $request->id),
            fn () => app(PaymentReviewService::class)->reject(Admin::factory()->create(), $request->id, 'no'),
        ] as $action) {
            try {
                $action();
                $this->fail('The action must fail.');
            } catch (RuntimeException) {
                $this->assertSame(CouponUseState::Reserved, CouponUse::sole()->state);
                $this->assertNull(CouponUse::sole()->confirmed_at);
                $this->assertNull(CouponUse::sole()->released_at);
                $this->assertSame(PaymentRequestStatus::Pending, $request->fresh()->status);
            }
        }
    }

    public function test_status_order_is_used_reserved_disabled_expired_unused_in_sql_and_in_code(): void
    {
        $package = Package::factory()->create();
        $active = CouponBatch::factory()->create(['package_ids' => [$package->id]]);
        $ended = CouponBatch::factory()->create(['package_ids' => [$package->id], 'starts_at' => now()->subMonth(), 'ends_at' => now()->subDay()]);
        $user = $this->user();
        $use = fn (Coupon $coupon, CouponUseState $state) => CouponUse::create(['coupon_id' => $coupon->id, 'user_id' => $user->id, 'payment_request_id' => 1, 'state' => $state, 'reserved_at' => now()]);

        $usedAndDisabled = Coupon::factory()->for($active, 'batch')->create(['is_disabled' => true]);
        $use($usedAndDisabled, CouponUseState::Confirmed);
        $reservedWhileExpired = Coupon::factory()->for($ended, 'batch')->create();
        $use($reservedWhileExpired, CouponUseState::Reserved);
        $disabled = Coupon::factory()->for($active, 'batch')->create(['is_disabled' => true]);
        $releasedOnly = Coupon::factory()->for($active, 'batch')->create();
        $use($releasedOnly, CouponUseState::Released);
        $expired = Coupon::factory()->for($ended, 'batch')->create();
        $reservedAndConfirmed = Coupon::factory()->for($active, 'batch')->create();
        $use($reservedAndConfirmed, CouponUseState::Reserved);
        $use($reservedAndConfirmed, CouponUseState::Confirmed);

        $this->assertSame(CouponStatus::Used, $usedAndDisabled->fresh()->status());
        $this->assertSame(CouponStatus::Reserved, $reservedWhileExpired->fresh()->status());
        $this->assertSame(CouponStatus::Disabled, $disabled->fresh()->status());
        $this->assertSame(CouponStatus::Unused, $releasedOnly->fresh()->status());
        $this->assertSame(CouponStatus::Expired, $expired->fresh()->status());
        $this->assertSame(CouponStatus::Used, $reservedAndConfirmed->fresh()->status());

        $counts = app(CouponRepository::class)->countsByStatus('batch', [$active->id, $ended->id]);
        $this->assertSame(['unused' => 1, 'reserved' => 0, 'used' => 2, 'expired' => 0, 'disabled' => 1], $counts[$active->id]);
        $this->assertSame(['unused' => 0, 'reserved' => 1, 'used' => 0, 'expired' => 1, 'disabled' => 0], $counts[$ended->id]);
    }
}
