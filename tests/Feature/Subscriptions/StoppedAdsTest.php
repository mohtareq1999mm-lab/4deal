<?php

namespace Tests\Feature\Subscriptions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Ads\Enums\AdStatus;
use Modules\Notification\Services\NotificationTextRenderer;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\Support\BuildsStoppedAds;
use Tests\TestCase;

/**
 * TC-E4-09-02, 04, 05 and 10: moving stopped ads, what a return does to an ad, the return notification and the owner's
 * choice (PLAN D6, D12, D18).
 */
class StoppedAdsTest extends TestCase
{
    use BuildsStoppedAds, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));
        $this->setUpStoppedAds();
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($this->user));
    }

    public function test_t_c_e4_09_02_owner_moves_stopped_ads_into_another_subscription_with_room(): void
    {
        $ended = $this->endedSubscription();
        $live = $this->stoppedAd($ended, 1, 10);
        $waiting = $this->waitingAd($ended, 2, 3);
        $target = $this->grantRunning(1);
        $this->postJson("/api/v1/me/ads/{$live->id}/move-to-subscription", ['subscription_id' => $target->id])->assertOk()->assertJsonPath('data.status', 'live');

        $live->refresh();
        $this->assertSame([$target->id, 1], [$live->subscription_id, $live->subscription_position]);
        $this->assertEquals($target->ends_at, $live->expires_at);
        $this->assertNull($live->stopped_at);
        $this->postJson("/api/v1/me/ads/{$waiting->id}/move-to-subscription", ['subscription_id' => $target->id])->assertStatus(409)->assertJsonPath('code', 'subscriptions.no_ads_left');
        $this->assertSame($ended->id, $waiting->refresh()->subscription_id);
        $this->postJson("/api/v1/me/ads/{$waiting->id}/move-to-subscription", ['subscription_id' => $ended->id])->assertStatus(409)->assertJsonPath('code', 'subscriptions.ended');
    }

    public function test_t_c_e4_09_04_returned_ad_runs_until_the_new_end_without_review(): void
    {
        $ended = $this->endedSubscription();
        $ad = $this->stoppedAd($ended, 1, 10);
        $new = $this->grantRunning(2);

        $ad->refresh();
        $this->assertSame(AdStatus::Live, $ad->status);
        $this->assertEquals(now(), $ad->published_at);
        $this->assertEquals($new->ends_at, $ad->expires_at);
        $this->getJson("/api/v1/ads/{$ad->id}")->assertOk();
    }

    public function test_t_c_e4_09_05_return_notification_gives_places_left(): void
    {
        $ended = $this->endedSubscription();
        $this->stoppedAd($ended, 1, 10);
        $this->stoppedAd($ended, 2, 20);
        $this->grantRunning(5);

        $this->assertSame(['ads_returned'], $this->adsEvents());
        $params = $this->lastParams('ads_returned');
        $this->assertSame([2, 3], [$params['count'], $params['left']]);

        foreach (['ar', 'en'] as $locale) {
            $text = app(NotificationTextRenderer::class)->render(['event' => 'ads_returned', 'params' => $params], $locale);
            $this->assertStringContainsString('3', $text);
            $this->assertStringNotContainsString(':left', $text);
        }
    }

    public function test_t_c_e4_09_10_owner_choice_keeps_chosen_ads_and_removes_the_rest(): void
    {
        $ended = $this->endedSubscription();
        $oldest = $this->stoppedAd($ended, 1, 30);
        $middle = $this->stoppedAd($ended, 2, 20);
        $newest = $this->stoppedAd($ended, 3, 10);
        $new = $this->grantRunning(2);

        $this->postJson("/api/v1/me/subscriptions/{$new->id}/choice", ['ad_ids' => [$oldest->id, $middle->id, $newest->id]])->assertStatus(422);
        $this->postJson("/api/v1/me/subscriptions/{$new->id}/choice", ['ad_ids' => [$newest->id, $middle->id]])->assertOk()->assertJsonPath('data.kept', 2)->assertJsonPath('data.removed', 1);

        $this->assertSame($new->id, $newest->refresh()->subscription_id);
        $this->assertSame($new->id, $middle->refresh()->subscription_id);
        $this->assertSame(AdStatus::Live, $newest->status);
        $this->assertSoftDeleted('ads', ['id' => $oldest->id]);
        $this->assertNull($new->refresh()->choice_ends_at);
        $this->assertSame(['ads_choice_open', 'ads_returned'], $this->adsEvents());
        $this->postJson("/api/v1/me/subscriptions/{$new->id}/choice", ['ad_ids' => [$newest->id]])->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
    }

    public function test_choice_refuses_another_users_subscription_and_ads_that_are_not_stopped(): void
    {
        $ended = $this->endedSubscription();
        $this->stoppedAd($ended, 1, 30);
        $other = $this->stoppedAd($ended, 2, 20);
        $new = $this->grantRunning(1);
        $stranger = Subscription::factory()->create(['status' => SubscriptionStatus::Active, 'choice_ends_at' => now()->addDay()]);
        $live = $this->stoppedAd($ended, 3, 5);
        $live->update(['status' => AdStatus::Live, 'stopped_at' => null]);

        $this->postJson("/api/v1/me/subscriptions/{$stranger->id}/choice", ['ad_ids' => [$other->id]])->assertNotFound();
        $this->postJson("/api/v1/me/subscriptions/{$new->id}/choice", ['ad_ids' => [$live->id]])->assertStatus(422);
        $this->assertNotNull($new->refresh()->choice_ends_at);
    }
}
