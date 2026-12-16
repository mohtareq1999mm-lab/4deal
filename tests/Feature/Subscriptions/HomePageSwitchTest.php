<?php

namespace Tests\Feature\Subscriptions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Ads\Models\Ad;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * TC-E4-02-01, 02, 04: the owner's "show on home page" switch and the rights shown on a paid ad.
 */
class HomePageSwitchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['status' => UserStatus::Active]);
        $this->withToken(JWTAuth::fromUser($this->user));
    }

    private function subscription(array $attributes = []): Subscription
    {
        return Subscription::factory()->active()->create($attributes + ['user_id' => $this->user->id, 'ads_count' => 4, 'home_page_slots' => 2]);
    }

    private function liveAd(Subscription $subscription, int $position, array $attributes = []): Ad
    {
        return Ad::factory()->live()->inSubscription($subscription, $position)->create($attributes);
    }

    private function switchTo(Ad $ad, bool $on): TestResponse
    {
        return $this->putJson("/api/v1/me/ads/{$ad->id}/home-page", ['show_on_home_page' => $on]);
    }

    public function test_t_c_e4_02_01_owner_switches_home_page_on_up_to_the_package_number(): void
    {
        $subscription = $this->subscription();
        [$first, $second, $third] = [$this->liveAd($subscription, 1), $this->liveAd($subscription, 2), $this->liveAd($subscription, 3)];

        $this->switchTo($first, true)->assertOk()->assertJsonPath('data.show_on_home_page', true);
        $this->switchTo($second, true)->assertOk();
        $this->switchTo($third, true)->assertStatus(409)->assertJsonPath('code', 'subscriptions.no_home_page_left');

        $card = $this->getJson('/api/v1/me/subscriptions')->assertOk()->json('data.subscriptions.0');
        $this->assertSame([2, 2, 0], [$card['home_page_slots'], $card['home_page_used'], $card['home_page_left']]);

        $this->switchTo($first, false)->assertOk()->assertJsonPath('data.show_on_home_page', false);
        $this->switchTo($third, true)->assertOk();
        $this->assertSame(0, $this->getJson('/api/v1/me/subscriptions')->json('data.subscriptions.0.home_page_left'));
    }

    public function test_t_c_e4_02_02_home_page_switch_is_refused_on_a_non_live_ad_or_ended_subscription(): void
    {
        $subscription = $this->subscription();
        $paused = Ad::factory()->paused()->inSubscription($subscription, 1)->create();
        $free = Ad::factory()->live()->create(['user_id' => $this->user->id]);
        $other = Ad::factory()->live()->inSubscription($this->subscription(), 1)->create(['user_id' => User::factory()]);

        $this->switchTo($paused, true)->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->switchTo($free, true)->assertStatus(409)->assertJsonPath('code', 'ads.invalid_state');
        $this->switchTo($other, true)->assertNotFound();

        $ended = $this->subscription(['status' => SubscriptionStatus::Ended, 'ends_at' => now()->subDay()]);
        $this->switchTo($this->liveAd($ended, 1), true)->assertStatus(409)->assertJsonPath('code', 'subscriptions.ended');
        $this->assertDatabaseMissing('ads', ['show_on_home_page' => true]);
    }

    public function test_t_c_e4_02_04_ad_response_exposes_top_of_category_and_related_ads_rights(): void
    {
        $subscription = $this->subscription(['top_of_category' => true, 'related_ads' => false]);
        $ad = $this->liveAd($subscription, 1);
        $free = Ad::factory()->live()->create(['user_id' => $this->user->id]);

        $this->getJson("/api/v1/me/ads/{$ad->id}")->assertOk()
            ->assertJsonPath('data.rights', ['top_of_category' => true, 'related_ads' => false, 'home_page' => false]);
        $this->getJson("/api/v1/me/ads/{$free->id}")->assertOk()->assertJsonPath('data.rights', null);
    }
}
