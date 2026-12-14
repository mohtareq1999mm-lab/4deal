<?php

namespace Tests\Integration\Ads;

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Events\AdExpired;
use Modules\Ads\Models\Ad;
use Modules\Catalog\Models\Category;
use Tests\TestCase;

/**
 * TC-E3-03-08, TC-E3-05-03 and TC-E2-01-29: `ads:expire`.
 */
class ExpireAdsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00:00', 'UTC'));
    }

    public function test_t_c_e3_03_08_expire_command_moves_live_and_paused_ads_to_expired(): void
    {
        Event::fake([AdExpired::class]);
        $live = Ad::factory()->live()->create(['expires_at' => now()->subMinute()]);
        $paused = Ad::factory()->paused()->create(['expires_at' => now()->subHour()]);
        $stillLive = Ad::factory()->live()->create(['expires_at' => now()->addMinute()]);
        $pending = Ad::factory()->create();
        $suspended = Ad::factory()->suspended()->create(['expires_at' => now()->subDay()]);
        $deleted = Ad::factory()->live()->create(['expires_at' => now()->subDay()]);
        $deleted->delete();

        $this->artisan('ads:expire')->assertSuccessful();

        $this->assertSame(AdStatus::Expired, $live->fresh()->status);
        $this->assertSame(AdStatus::Expired, $paused->fresh()->status);
        $this->assertSame(AdStatus::Live, $stillLive->fresh()->status);
        $this->assertSame(AdStatus::Pending, $pending->fresh()->status);
        $this->assertSame(AdStatus::Suspended, $suspended->fresh()->status);
        $this->assertSame(AdStatus::Live, Ad::withTrashed()->find($deleted->id)->status);
        Event::assertDispatchedTimes(AdExpired::class, 2);
        Event::assertDispatched(AdExpired::class, fn (AdExpired $event): bool => $event->adId === $live->id && $event->userId === $live->user_id);

        $this->artisan('ads:expire')->assertSuccessful();
        Event::assertDispatchedTimes(AdExpired::class, 2);
    }

    public function test_t_c_e3_05_03_paused_ad_expires_on_its_date(): void
    {
        $ad = Ad::factory()->paused()->create(['expires_at' => '2026-12-14 21:59:59']);

        $this->artisan('ads:expire')->assertSuccessful();
        $this->assertSame(AdStatus::Paused, $ad->fresh()->status, 'still inside its last Cairo day');

        $this->travelTo(CarbonImmutable::parse('2026-12-15 00:30:00', 'UTC'));
        $this->artisan('ads:expire')->assertSuccessful();
        $this->assertSame(AdStatus::Expired, $ad->fresh()->status);
    }

    public function test_t_c_e2_01_29_ads_under_hidden_category_expire_normally(): void
    {
        $hidden = Category::factory()->childOf(Category::factory()->create())->hidden()->create();
        $ad = Ad::factory()->live()->create(['category_id' => $hidden->id, 'expires_at' => now()->subHour()]);

        $this->artisan('ads:expire')->assertSuccessful();

        $this->assertSame(AdStatus::Expired, $ad->fresh()->status);
    }

    public function test_the_command_is_scheduled_daily_after_the_cairo_midnight(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'ads:expire'));

        $this->assertNotNull($event);
        $this->assertSame('5 0 * * *', $event->expression);
        $this->assertSame('Africa/Cairo', (string) $event->timezone);
        $this->assertTrue($event->onOneServer);
    }
}
