<?php

namespace Tests\Integration\Coupons;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponBatch;
use Modules\Coupons\Models\Partner;
use Modules\Coupons\Services\CouponBatchService;
use Modules\Coupons\Support\CouponCodeGenerator;
use Modules\Subscriptions\Models\Package;
use Tests\TestCase;

class CouponBatchCreationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function values(int $quantity, Package $package, Partner $partner): array
    {
        return [
            'partner_id' => $partner->id,
            'name' => 'Deal',
            'quantity' => $quantity,
            'prefix' => 'KFC',
            'digits' => 6,
            'discount_type' => 'fixed',
            'discount_value' => 30,
            'starts_at' => '2026-12-21',
            'ends_at' => '2026-12-31',
            'uses_per_coupon' => 2,
            'package_ids' => [$package->id],
        ];
    }

    public function test_t_c_e6_02_05_collision_makes_a_new_code(): void
    {
        Coupon::factory()->create(['code' => 'KFC000001']);
        $this->app->instance(CouponCodeGenerator::class, new class extends CouponCodeGenerator
        {
            /** @var list<string> */
            private array $queue = ['000001', '000002', '000002', '000003'];

            private int $next = 100;

            public function make(string $prefix, int $digits): string
            {
                return $prefix.($this->queue ? array_shift($this->queue) : (string) $this->next++);
            }
        });

        $batch = $this->app->make(CouponBatchService::class)
            ->create(Admin::factory()->create(), $this->values(4, Package::factory()->create(), Partner::factory()->create()));

        $codes = Coupon::where('coupon_batch_id', $batch->id)->pluck('code')->all();
        $this->assertCount(4, $codes);
        $this->assertCount(4, array_unique($codes));
        $this->assertNotContains('KFC000001', $codes);
        $this->assertContains('KFC000002', $codes);
        $this->assertContains('KFC000003', $codes);
    }

    public function test_t_c_e6_02_06_limits_dates_discount_and_packages_are_saved(): void
    {
        $package = Package::factory()->create();
        $batch = $this->app->make(CouponBatchService::class)
            ->create(Admin::factory()->create(), $this->values(1, $package, Partner::factory()->create()));

        $saved = CouponBatch::findOrFail($batch->id);
        $this->assertSame(2, $saved->uses_per_coupon);
        $this->assertSame('fixed', $saved->discount_type);
        $this->assertSame(30, $saved->discount_value);
        $this->assertSame([$package->id], $saved->package_ids);
        $this->assertSame('KFC', $saved->prefix);
        $this->assertSame('2026-12-20 22:00:00', $saved->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-31 21:59:59', $saved->ends_at->utc()->format('Y-m-d H:i:s'));
    }
}
