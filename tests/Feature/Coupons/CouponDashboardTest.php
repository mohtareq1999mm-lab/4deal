<?php

namespace Tests\Feature\Coupons;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Admin\Models\Admin;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponBatch;
use Modules\Coupons\Models\CouponUse;
use Modules\Coupons\Models\Partner;
use Modules\Coupons\Services\CouponService;
use Modules\Identity\Models\User;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * E6-05 Coupon dashboard: list with filters and counts, and the detail with who used a code and when.
 */
class CouponDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
        $this->travelTo(Carbon::parse('2026-12-20 10:00:00'));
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

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function use(Coupon $coupon, int $requestId, string $state, array $attributes = []): CouponUse
    {
        return CouponUse::create($attributes + [
            'coupon_id' => $coupon->id,
            'user_id' => User::factory()->create()->id,
            'payment_request_id' => $requestId,
            'state' => $state,
            'reserved_at' => now(),
        ]);
    }

    /**
     * One coupon of the batch in four states: unused, reserved, used, disabled.
     *
     * @return array<string, Coupon>
     */
    private function oneOfEach(CouponBatch $batch): array
    {
        $make = fn (array $attributes = []): Coupon => Coupon::factory()->for($batch, 'batch')->create($attributes);
        $coupons = ['unused' => $make(), 'reserved' => $make(), 'used' => $make(), 'disabled' => $make(['is_disabled' => true])];
        $this->use($coupons['reserved'], 1, 'reserved');
        $this->use($coupons['used'], 2, 'confirmed', ['confirmed_at' => now()]);

        return $coupons;
    }

    public function test_t_c_e6_05_01_list_filters_by_partner_batch_and_status(): void
    {
        $admin = $this->actingAsAdminWith(['coupons.view']);
        $batch = CouponBatch::factory()->for(Partner::factory())->create();
        $coupons = $this->oneOfEach($batch);
        $expiredBatch = CouponBatch::factory()->for($batch->partner)->create(['starts_at' => now()->subMonth(), 'ends_at' => now()->subDay()]);
        $expired = Coupon::factory()->for($expiredBatch, 'batch')->create();
        $other = Coupon::factory()->for(CouponBatch::factory()->for(Partner::factory()), 'batch')->create();

        $all = $admin->getJson('/api/v1/admin/coupons')->assertOk();
        $this->assertCount(6, $all->json('data'));
        $this->assertSame(6, $all->json('meta.total'));

        $ids = fn (string $query): array => collect($admin->getJson('/api/v1/admin/coupons?'.$query)->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
        $this->assertEqualsCanonicalizing([...array_values(array_map(fn (Coupon $coupon): int => $coupon->id, $coupons)), $expired->id], $ids('partner_id='.$batch->partner_id));
        $this->assertSame([$other->id], $ids('partner_id='.$other->batch->partner_id));
        $this->assertSame([$expired->id], $ids('batch_id='.$expiredBatch->id));
        $this->assertSame([$coupons['used']->id], $ids('status=used'));
        $this->assertSame([$coupons['reserved']->id], $ids('status=reserved'));
        $this->assertSame([$coupons['disabled']->id], $ids('status=disabled'));
        $this->assertSame([$expired->id], $ids('status=expired'));
        $this->assertEqualsCanonicalizing([$coupons['unused']->id, $other->id], $ids('status=unused'));
        $this->assertSame([$coupons['used']->id], $ids('status=used&partner_id='.$batch->partner_id));
        $this->assertSame([], $ids('status=used&batch_id='.$expiredBatch->id));

        $row = collect($all->json('data'))->firstWhere('id', $coupons['used']->id);
        $this->assertSame('used', $row['status']);
        $this->assertSame(0, $row['uses_left']);
        $this->assertSame($batch->id, $row['batch']['id']);
        $this->assertSame($batch->partner->name, $row['partner']['name']);

        $admin->getJson('/api/v1/admin/coupons?status=nope')->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->assertCount(2, $admin->getJson('/api/v1/admin/coupons?per_page=2')->json('data'));
    }

    public function test_t_c_e6_05_02_counts_match_the_coupons_after_reserve_confirm_and_release(): void
    {
        $admin = $this->actingAsAdminWith(['coupons.view']);
        $batch = CouponBatch::factory()->for(Partner::factory())->create();
        $coupons = $this->oneOfEach($batch);
        Coupon::factory()->for(CouponBatch::factory(), 'batch')->create();
        $counts = fn (string $query = ''): array => $admin->getJson('/api/v1/admin/coupons?'.$query)->assertOk()->json('meta.counts');

        $this->assertEquals(['unused' => 2, 'reserved' => 1, 'used' => 1, 'expired' => 0, 'disabled' => 1], $counts());
        $this->assertEquals(['unused' => 1, 'reserved' => 1, 'used' => 1, 'expired' => 0, 'disabled' => 1], $counts('batch_id='.$batch->id));

        // Counts ignore the status filter and the page size: they cover the whole filtered set.
        $this->assertEquals($counts('batch_id='.$batch->id), $counts('batch_id='.$batch->id.'&status=used&per_page=1'));

        // The reserved coupon is confirmed; the unused one is reserved by a request that is then rejected.
        $service = app(CouponService::class);
        $service->confirm(1);
        $this->use($coupons['unused'], 3, 'reserved');
        $this->assertEquals(['unused' => 0, 'reserved' => 1, 'used' => 2, 'expired' => 0, 'disabled' => 1], $counts('batch_id='.$batch->id));

        $service->release(3);
        $this->assertEquals(['unused' => 1, 'reserved' => 0, 'used' => 2, 'expired' => 0, 'disabled' => 1], $counts('batch_id='.$batch->id));

        // A used coupon stays used after it is disabled; the batch ending turns the unused one into expired.
        $coupons['used']->update(['is_disabled' => true]);
        $batch->update(['ends_at' => now()->subDay()]);
        $this->assertEquals(['unused' => 0, 'reserved' => 0, 'used' => 2, 'expired' => 1, 'disabled' => 1], $counts('batch_id='.$batch->id));
    }

    public function test_t_c_e6_05_04_coupon_detail_shows_who_used_it_and_when(): void
    {
        $admin = $this->actingAsAdminWith(['coupons.view']);
        $batch = CouponBatch::factory()->for(Partner::factory())->create(['uses_per_coupon' => 3]);
        $coupon = Coupon::factory()->for($batch, 'batch')->create();
        $confirmed = User::factory()->create(['name' => 'Mona Ali', 'email' => 'mona@example.test', 'mobile' => '01012345678']);
        $released = User::factory()->create(['name' => 'Omar Said', 'email' => 'omar@example.test', 'mobile' => null]);
        $this->use($coupon, 41, 'confirmed', ['user_id' => $confirmed->id, 'reserved_at' => '2026-12-19 08:00:00', 'confirmed_at' => '2026-12-19 09:00:00']);
        $this->use($coupon, 42, 'released', ['user_id' => $released->id, 'reserved_at' => '2026-12-19 10:00:00', 'released_at' => '2026-12-19 11:00:00']);

        $response = $admin->getJson('/api/v1/admin/coupons/'.$coupon->id)->assertOk();

        $response->assertJsonPath('data.id', $coupon->id)
            ->assertJsonPath('data.code', $coupon->code)
            ->assertJsonPath('data.status', 'used')
            ->assertJsonPath('data.uses_left', 2)
            ->assertJsonPath('data.batch.id', $batch->id)
            ->assertJsonPath('data.partner.id', $batch->partner_id)
            ->assertJsonCount(2, 'data.uses')
            ->assertJsonPath('data.uses.0.user.name', 'Mona Ali')
            ->assertJsonPath('data.uses.0.user.email', 'mona@example.test')
            ->assertJsonPath('data.uses.0.user.mobile', '01012345678')
            ->assertJsonPath('data.uses.0.payment_request_id', 41)
            ->assertJsonPath('data.uses.0.state', 'confirmed')
            ->assertJsonPath('data.uses.0.released_at', null)
            ->assertJsonPath('data.uses.1.user.mobile', null)
            ->assertJsonPath('data.uses.1.payment_request_id', 42)
            ->assertJsonPath('data.uses.1.state', 'released')
            ->assertJsonPath('data.uses.1.confirmed_at', null);
        $this->assertNotNull($response->json('data.uses.0.reserved_at'));
        $this->assertNotNull($response->json('data.uses.0.confirmed_at'));
        $this->assertNotNull($response->json('data.uses.1.released_at'));

        $admin->getJson('/api/v1/admin/coupons/999999')->assertNotFound();
    }

    public function test_t_c_e6_05_05_dashboard_needs_coupons_view(): void
    {
        $coupon = Coupon::factory()->create();

        $this->getJson('/api/v1/admin/coupons')->assertUnauthorized();
        $nobody = $this->actingAsAdminWith([]);
        $nobody->getJson('/api/v1/admin/coupons')->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
        $nobody->getJson('/api/v1/admin/coupons/'.$coupon->id)->assertForbidden();

        $manager = $this->actingAsAdminWith(['coupons.manage']);
        $manager->getJson('/api/v1/admin/coupons')->assertForbidden();

        $viewer = $this->actingAsAdminWith(['coupons.view']);
        $viewer->getJson('/api/v1/admin/coupons')->assertOk();
        $viewer->getJson('/api/v1/admin/coupons/'.$coupon->id)->assertOk();
    }
}
