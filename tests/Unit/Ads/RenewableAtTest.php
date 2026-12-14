<?php

namespace Tests\Unit\Ads;

use App\Support\Time\BusinessTime;
use Carbon\CarbonImmutable;
use Mockery;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Repositories\AdRepository;
use Modules\Ads\Services\AllowanceService;
use Modules\Identity\Repositories\UserRepository;
use Modules\Settings\Settings;
use Tests\TestCase;

/**
 * TC-E3-03-13: `renewable_at` counts one month from the original publication day.
 */
class RenewableAtTest extends TestCase
{
    private function service(bool $renewalOn): AllowanceService
    {
        $settings = Mockery::mock(Settings::class);
        $settings->shouldReceive('get')->with('free_allowance_renews_monthly')->andReturn($renewalOn);

        return new AllowanceService(Mockery::mock(AdRepository::class), Mockery::mock(UserRepository::class), $settings, new BusinessTime);
    }

    private function expiredAd(string $publishedAt): Ad
    {
        return new Ad(['status' => AdStatus::Expired, 'published_at' => CarbonImmutable::parse($publishedAt, 'UTC')]);
    }

    public function test_t_c_e3_03_13_renewable_at_uses_the_monthly_cycle_on_the_31st(): void
    {
        $this->assertSame('2026-02-28 12:00', $this->service(true)->renewableAt($this->expiredAd('2026-01-31 12:00'))->utc()->format('Y-m-d H:i'));
        $this->assertSame('2026-12-30 09:30', $this->service(true)->renewableAt($this->expiredAd('2026-11-30 09:30'))->utc()->format('Y-m-d H:i'));
        $this->assertSame('2026-06-30 08:00', $this->service(true)->renewableAt($this->expiredAd('2026-05-31 08:00'))->utc()->format('Y-m-d H:i'));
    }

    public function test_renewable_at_is_null_when_renewal_is_off_or_the_ad_is_not_expired(): void
    {
        $this->assertNull($this->service(false)->renewableAt($this->expiredAd('2026-01-31 12:00')));
        $this->assertNull($this->service(true)->renewableAt(new Ad(['status' => AdStatus::Live, 'published_at' => now()])));
    }
}
