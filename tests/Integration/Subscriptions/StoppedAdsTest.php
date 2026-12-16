<?php

namespace Tests\Integration\Subscriptions;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Repositories\AdRepository;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use Modules\Notification\Models\NotificationReminder;
use Tests\Support\BuildsStoppedAds;
use Tests\TestCase;

/**
 * TC-E4-09-01, 03, 06 to 09, 11 and TC-E4-08-08: the grace period, the return after a new grant and the choice window,
 * all driven by `subscriptions:tick` and the grant (PLAN D6, D11, D12, D13, D18, D19).
 */
class StoppedAdsTest extends TestCase
{
    use BuildsStoppedAds, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00', 'Africa/Cairo'));
        $this->setUpStoppedAds();
    }

    private function tick(): void
    {
        $this->artisan('subscriptions:tick')->assertSuccessful();
    }

    public function test_t_c_e4_09_01_grace_reminder_on_day_5_and_soft_delete_after_day_7(): void
    {
        $ended = $this->endedSubscription();
        $ended->update(['ends_at' => now()]);
        $live = $this->stoppedAd($ended, 1, 10);
        $waiting = $this->waitingAd($ended, 2, 3);

        $this->tick();
        $this->assertSame([], $this->adsEvents(), 'nothing on day 0');

        $this->travelTo(now()->addDays(5)->addMinute());
        $this->tick();
        $this->tick();
        $this->assertSame(['ads_grace_reminder'], $this->adsEvents(), 'one reminder on day 5, once');
        $this->assertSame(2, $this->lastParams('ads_grace_reminder')['count']);
        $this->assertSame(2, $this->lastParams('ads_grace_reminder')['days']);

        $this->travelTo(now()->addDays(2));
        $this->tick();
        $this->tick();

        foreach ([$live, $waiting] as $ad) {
            $this->assertSoftDeleted('ads', ['id' => $ad->id]);
            $this->assertNull(Ad::withTrashed()->find($ad->id)->subscription_position, 'the unique index must not keep a deleted ad\'s place');
        }

        $this->assertSame(['ads_grace_reminder', 'ads_deleted_after_grace'], $this->adsEvents());
        $this->assertSame(2, $this->lastParams('ads_deleted_after_grace')['count']);
        $this->assertSame(7, $this->lastParams('ads_deleted_after_grace')['days']);
    }

    public function test_t_c_e4_09_03_new_grant_returns_stopped_ads_oldest_first_across_subscriptions(): void
    {
        $first = $this->endedSubscription();
        $second = $this->endedSubscription();
        $middle = $this->stoppedAd($first, 1, 20);
        $newest = $this->stoppedAd($first, 2, 10);
        $oldest = $this->stoppedAd($second, 1, 30);

        $new = $this->grantRunning(3);

        $this->assertSame([1, 2, 3], [$oldest->refresh()->subscription_position, $middle->refresh()->subscription_position, $newest->refresh()->subscription_position]);

        foreach ([$oldest, $middle, $newest] as $ad) {
            $this->assertSame($new->id, $ad->subscription_id);
            $this->assertSame(AdStatus::Live, $ad->status);
            $this->assertNull($ad->stopped_at);
        }

        $this->assertSame(['ads_returned'], $this->adsEvents());
    }

    public function test_t_c_e4_09_06_returned_pending_ad_reenters_the_queue_at_its_original_time(): void
    {
        $ended = $this->endedSubscription();
        $waiting = $this->waitingAd($ended, 1, 3);
        $submittedAt = $waiting->submitted_at;
        $queue = fn (): array => app(AdRepository::class)->paginateReviewQueue([], 50)->pluck('id')->all();

        $this->assertNotContains($waiting->id, $queue());

        $new = $this->grantRunning(2);

        $waiting->refresh();
        $this->assertSame(AdStatus::Pending, $waiting->status);
        $this->assertSame($new->id, $waiting->subscription_id);
        $this->assertEquals($submittedAt, $waiting->submitted_at);
        $this->assertNull($waiting->stopped_at);
        $this->assertContains($waiting->id, $queue());
    }

    public function test_t_c_e4_09_07_failed_return_takes_no_place_and_keeps_its_own_clock(): void
    {
        $ended = $this->endedSubscription();
        $hidden = Category::factory()->childOf(Category::factory()->create())->hidden()->create();
        app(CategoryTree::class)->forget();
        $good = $this->stoppedAd($ended, 1, 10);
        $bad = $this->stoppedAd($ended, 2, 20, ['category_id' => $hidden->id]);
        $clock = $bad->stopped_at;

        $new = $this->grantRunning(1);

        $this->assertSame($new->id, $good->refresh()->subscription_id);
        $bad->refresh();
        $this->assertSame($ended->id, $bad->subscription_id, 'it stays in the ended subscription');
        $this->assertSame(AdStatus::Expired, $bad->status);
        $this->assertEquals($clock, $bad->stopped_at);
        $this->assertArrayHasKey('category_id', $bad->needs_edit);
        $this->assertNull($new->refresh()->choice_ends_at, 'a failed ad is not a reason to open a window');
        $this->assertSame(1, $this->lastParams('ads_returned')['count']);
        $this->assertSame(0, $this->lastParams('ads_returned')['left']);

        $this->travelTo($clock->copy()->addDays(7)->addMinute());
        $this->tick();

        $this->assertSoftDeleted('ads', ['id' => $bad->id]);
        $this->assertSame(AdStatus::Live, $good->refresh()->status);
    }

    public function test_t_c_e4_09_08_choice_window_opens_when_ads_do_not_fit(): void
    {
        $ended = $this->endedSubscription();
        $ads = [$this->stoppedAd($ended, 1, 30), $this->stoppedAd($ended, 2, 20), $this->stoppedAd($ended, 3, 10)];

        $new = $this->grantRunning(2);

        $this->assertEquals(now()->addDays(2), $new->refresh()->choice_ends_at);

        foreach ($ads as $ad) {
            $this->assertSame(AdStatus::Expired, $ad->refresh()->status, 'nothing returns before the owner chooses');
            $this->assertSame($ended->id, $ad->subscription_id);
        }

        $this->assertSame(['ads_choice_open'], $this->adsEvents());
        $this->assertSame(3, $this->lastParams('ads_choice_open')['count']);
        $this->assertSame(2, $this->lastParams('ads_choice_open')['places']);
    }

    public function test_t_c_e4_09_09_choice_window_warnings_at_open_24h_and_6h_before_end_once(): void
    {
        $ended = $this->endedSubscription();
        $this->stoppedAd($ended, 1, 30);
        $this->stoppedAd($ended, 2, 20);
        $new = $this->grantRunning(1);
        $opened = now();

        $this->tick();
        $this->assertSame(['ads_choice_open'], $this->adsEvents());

        $this->travelTo($opened->copy()->addHours(24));
        $this->tick();
        $this->tick();
        $this->assertSame(['ads_choice_open', 'ads_choice_24h'], $this->adsEvents());

        // Notification::fake() delivers nothing, so mark the claims delivered the way NotificationSent does.
        NotificationReminder::query()->update(['sent_at' => now()]);

        $this->travelTo($opened->copy()->addHours(42));
        $this->tick();
        $this->tick();
        $this->assertSame(['ads_choice_open', 'ads_choice_24h', 'ads_choice_6h'], $this->adsEvents());
        $this->assertNotNull($new->refresh()->choice_ends_at);
    }

    public function test_t_c_e4_09_11_no_choice_keeps_the_oldest_and_removes_the_newest(): void
    {
        $ended = $this->endedSubscription();
        $oldest = $this->stoppedAd($ended, 1, 30);
        $middle = $this->stoppedAd($ended, 2, 20);
        $newest = $this->stoppedAd($ended, 3, 10);
        $new = $this->grantRunning(2);

        $this->travelTo(now()->addDays(2)->addMinute());
        $this->tick();
        $this->tick();

        $this->assertSame([$new->id, AdStatus::Live], [$oldest->refresh()->subscription_id, $oldest->status]);
        $this->assertSame([$new->id, AdStatus::Live], [$middle->refresh()->subscription_id, $middle->status]);
        $this->assertSoftDeleted('ads', ['id' => $newest->id]);
        $this->assertNull($new->refresh()->choice_ends_at);
        $this->assertSame(['ads_choice_open', 'ads_choice_applied'], $this->adsEvents());
        $this->assertSame(2, $this->lastParams('ads_choice_applied')['kept']);
        $this->assertSame(1, $this->lastParams('ads_choice_applied')['removed']);
    }

    public function test_t_c_e4_08_08_no_ad_is_deleted_while_a_choice_window_is_open(): void
    {
        $ended = $this->endedSubscription();
        $ended->update(['ends_at' => now()->subDays(6)]);
        $keep = $this->stoppedAd($ended, 1, 30);
        $drop = $this->stoppedAd($ended, 2, 20);
        $new = $this->grantRunning(1);

        $this->travelTo(now()->addDays(1)->addHours(12));
        $this->tick();

        foreach ([$keep, $drop] as $ad) {
            $this->assertNull(Ad::withTrashed()->find($ad->id)->deleted_at, 'past day 7, but the window is still open');
        }

        $this->travelTo(now()->addHours(13));
        $this->tick();

        $this->assertNull($new->refresh()->choice_ends_at);
        $this->assertSoftDeleted('ads', ['id' => $drop->id]);
        $this->assertSame(AdStatus::Live, $keep->refresh()->status);
    }
}
