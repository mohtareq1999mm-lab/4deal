<?php

namespace Tests\Integration\Subscriptions;

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Events\AdExpired;
use Modules\Ads\Models\Ad;
use Modules\Ads\Repositories\AdRepository;
use Modules\Notification\Models\NotificationReminder;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Notifications\SubscriptionEndedNotification;
use Modules\Subscriptions\Notifications\SubscriptionEndingNotification;
use Modules\Subscriptions\Notifications\SubscriptionStartedNotification;
use Tests\TestCase;

/**
 * TC-E4-08-01 to 06 and TC-E4-04-03, 07: the hourly `subscriptions:tick` (starts, reminders, end). The choice-window
 * and grace steps (TC-E4-08-08) belong to #67.
 */
class SubscriptionTickTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'Africa/Cairo'));
    }

    private function cairo(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, 'Africa/Cairo')->utc();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function purchaseGrantedAt(string $time, array $attributes = []): Subscription
    {
        return Subscription::factory()->create($attributes + ['period_days' => 30, 'created_at' => $this->cairo($time), 'updated_at' => $this->cairo($time)]);
    }

    private function activeEnding(string $time, array $attributes = []): Subscription
    {
        return Subscription::factory()->active()->create($attributes + ['starts_at' => $this->cairo('2026-12-01 10:00'), 'ends_at' => $this->cairo($time)]);
    }

    public function test_t_c_e4_08_01_tick_starts_day_8_purchases_and_due_gifts(): void
    {
        $due = $this->purchaseGrantedAt('2026-12-13 15:00');
        $notYet = $this->purchaseGrantedAt('2026-12-14 09:00');
        $gift = Subscription::factory()->create(['source' => SubscriptionSource::AdminGift, 'starts_at' => $this->cairo('2026-12-20 00:00'), 'ends_at' => $this->cairo('2026-12-30 23:59:59')]);
        $futureGift = Subscription::factory()->create(['source' => SubscriptionSource::AdminGift, 'starts_at' => $this->cairo('2026-12-21 00:00'), 'ends_at' => $this->cairo('2026-12-30 23:59:59')]);

        $this->artisan('subscriptions:tick')->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Active, $due->refresh()->status);
        $this->assertEquals($this->cairo('2026-12-20 00:00'), $due->starts_at);
        $this->assertEquals($this->cairo('2027-01-19 23:59:59'), $due->ends_at);
        $this->assertSame(SubscriptionStatus::Approved, $notYet->refresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $gift->refresh()->status);
        $this->assertEquals($this->cairo('2026-12-30 23:59:59'), $gift->ends_at);
        $this->assertSame(SubscriptionStatus::Approved, $futureGift->refresh()->status);
        Notification::assertSentToTimes($due->user, SubscriptionStartedNotification::class, 1);
        Notification::assertSentToTimes($gift->user, SubscriptionStartedNotification::class, 1);
        Notification::assertNotSentTo($notYet->user, SubscriptionStartedNotification::class);
        Notification::assertNotSentTo($futureGift->user, SubscriptionStartedNotification::class);
    }

    public function test_t_c_e4_04_03_purchase_starts_at_midnight_cairo_on_day_8(): void
    {
        $subscription = $this->purchaseGrantedAt('2026-12-13 15:00');

        $this->travelTo($this->cairo('2026-12-19 23:59:00'));
        $this->artisan('subscriptions:tick')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Approved, $subscription->refresh()->status, 'day 7 is not day 8');

        $this->travelTo($this->cairo('2026-12-20 00:00:00'));
        $this->artisan('subscriptions:tick')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Active, $subscription->refresh()->status);
        $this->assertEquals($this->cairo('2026-12-20 00:00:00'), $subscription->starts_at);
    }

    public function test_t_c_e4_08_02_tick_ends_subscriptions_and_stops_their_ads(): void
    {
        Event::fake([AdExpired::class]);
        $ended = $this->activeEnding('2026-12-20 11:00');
        $running = $this->activeEnding('2026-12-30 11:00');
        $live = Ad::factory()->live()->inSubscription($ended, 1)->create(['expires_at' => $ended->ends_at]);
        $paused = Ad::factory()->paused()->inSubscription($ended, 2)->create(['expires_at' => $ended->ends_at]);
        $other = Ad::factory()->live()->inSubscription($running, 1)->create();

        $this->artisan('subscriptions:tick')->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Ended, $ended->refresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $running->refresh()->status);

        foreach ([$live, $paused] as $ad) {
            $this->assertSame(AdStatus::Expired, $ad->refresh()->status);
            $this->assertEquals(now(), $ad->stopped_at);
        }

        $this->assertSame(AdStatus::Live, $other->refresh()->status);
        $this->assertNull($other->stopped_at);
        Event::assertDispatchedTimes(AdExpired::class, 2);
        Notification::assertSentToTimes($ended->user, SubscriptionEndedNotification::class, 1);
        Notification::assertNotSentTo($running->user, SubscriptionEndedNotification::class);
    }

    public function test_t_c_e4_04_07_end_stops_published_ads_and_holds_pending_ads_out_of_the_queue(): void
    {
        $subscription = $this->activeEnding('2026-12-20 11:00');
        $live = Ad::factory()->live()->inSubscription($subscription, 1)->create();
        $pending = Ad::factory()->pending()->inSubscription($subscription, 2)->create();
        $suspended = Ad::factory()->suspended()->inSubscription($subscription, 3)->create(['expires_at' => $subscription->ends_at]);

        $this->artisan('subscriptions:tick')->assertSuccessful();

        $this->assertSame(AdStatus::Expired, $live->refresh()->status);
        $this->assertSame(AdStatus::Pending, $pending->refresh()->status);
        $this->assertSame(2, $pending->subscription_position, 'a waiting ad keeps its place');
        $this->assertSame(AdStatus::Expired, $suspended->refresh()->statusAfterSuspension(), 'a suspended ad resolves to expired when reinstated');
        $this->assertSame([], Ad::query()->where('status', 'pending')->whereHas('subscription', fn ($query) => $query->where('status', 'active'))->pluck('id')->all());
    }

    public function test_t_c_e4_08_03_tick_sends_7_day_and_1_day_reminders_once(): void
    {
        $subscription = $this->activeEnding('2026-12-27 12:00');

        $this->artisan('subscriptions:tick')->assertSuccessful();
        Notification::assertSentToTimes($subscription->user, SubscriptionEndingNotification::class, 1);
        Notification::assertSentTo($subscription->user, SubscriptionEndingNotification::class, fn (SubscriptionEndingNotification $notification): bool => $notification->days === 7);

        // Notification::fake() delivers nothing, so mark the claims delivered the way NotificationSent does.
        NotificationReminder::query()->update(['sent_at' => now()]);

        $this->travelTo($this->cairo('2026-12-26 12:00:00'));
        $this->artisan('subscriptions:tick')->assertSuccessful();
        Notification::assertSentToTimes($subscription->user, SubscriptionEndingNotification::class, 2);
        Notification::assertSentTo($subscription->user, SubscriptionEndingNotification::class, fn (SubscriptionEndingNotification $notification): bool => $notification->days === 1);

        // Notification::fake() delivers nothing, so mark the claims delivered the way NotificationSent does.
        NotificationReminder::query()->update(['sent_at' => now()]);

        $this->travelTo($this->cairo('2026-12-26 18:00:00'));
        $this->artisan('subscriptions:tick')->assertSuccessful();
        Notification::assertSentToTimes($subscription->user, SubscriptionEndingNotification::class, 2);
    }

    public function test_t_c_e4_08_04_tick_run_twice_has_no_extra_effect(): void
    {
        $due = $this->purchaseGrantedAt('2026-12-13 15:00');
        $ending = $this->activeEnding('2026-12-26 12:00');
        $ended = $this->activeEnding('2026-12-20 11:00');
        $ad = Ad::factory()->live()->inSubscription($ended, 1)->create();

        $this->artisan('subscriptions:tick')->assertSuccessful();
        $stoppedAt = $ad->refresh()->stopped_at;
        $this->travelTo(now()->addMinute());
        $this->artisan('subscriptions:tick')->assertSuccessful();

        Notification::assertSentToTimes($due->user, SubscriptionStartedNotification::class, 1);
        Notification::assertSentToTimes($ending->user, SubscriptionEndingNotification::class, 1);
        Notification::assertSentToTimes($ended->user, SubscriptionEndedNotification::class, 1);
        $this->assertEquals($stoppedAt, $ad->refresh()->stopped_at);
        $this->assertEquals($this->cairo('2026-12-20 00:00'), $due->refresh()->starts_at);
    }

    public function test_t_c_e4_08_05_tick_after_a_missed_hour_catches_up_once(): void
    {
        $subscription = $this->activeEnding('2026-12-20 10:30');
        $ad = Ad::factory()->live()->inSubscription($subscription, 1)->create();

        $this->travelTo($this->cairo('2026-12-20 13:00:00'));
        $this->artisan('subscriptions:tick')->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Ended, $subscription->refresh()->status);
        $this->assertSame(AdStatus::Expired, $ad->refresh()->status);
        Notification::assertSentToTimes($subscription->user, SubscriptionEndedNotification::class, 1);

        $this->travelTo($this->cairo('2026-12-20 14:00:00'));
        $this->artisan('subscriptions:tick')->assertSuccessful();
        Notification::assertSentToTimes($subscription->user, SubscriptionEndedNotification::class, 1);
    }

    public function test_t_c_e4_08_06_ads_expire_still_handles_free_ads_only(): void
    {
        $subscription = $this->activeEnding('2026-12-30 11:00');
        $free = Ad::factory()->live()->create(['expires_at' => now()->subMinute()]);
        $paid = Ad::factory()->live()->inSubscription($subscription, 1)->create(['expires_at' => now()->addDays(5)]);

        $this->artisan('ads:expire')->assertSuccessful();

        $this->assertSame(AdStatus::Expired, $free->refresh()->status);
        $this->assertNull($free->stopped_at, 'a free ad is not "stopped"');
        $this->assertSame(AdStatus::Live, $paid->refresh()->status);
    }

    public function test_the_tick_is_scheduled_hourly_in_cairo_time(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains($event->command, 'subscriptions:tick'));

        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertSame('Africa/Cairo', (string) $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_soft_deleting_a_paid_ad_frees_its_place_for_the_unique_index(): void
    {
        $subscription = $this->activeEnding('2026-12-30 11:00');
        $ad = Ad::factory()->pending()->inSubscription($subscription, 1)->create();

        app(AdRepository::class)->delete($ad);

        $this->assertNull(Ad::withTrashed()->find($ad->id)->subscription_position);
        Ad::factory()->pending()->inSubscription($subscription, 1)->create();
        $this->assertSame(2, Ad::query()->where('subscription_id', $subscription->id)->count() + 1);
    }
}
