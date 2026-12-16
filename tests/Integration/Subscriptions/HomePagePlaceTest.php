<?php

namespace Tests\Integration\Subscriptions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Services\AdLifecycleService;
use Modules\Catalog\Models\Category;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Repositories\SubscriptionRepository;
use Tests\TestCase;

/**
 * TC-E4-02-03: a home page place is held only by a live ad; any stop frees it.
 */
class HomePagePlaceTest extends TestCase
{
    use RefreshDatabase;

    private function placesUsed(Subscription $subscription): int
    {
        return (int) app(SubscriptionRepository::class)->forUser($subscription->user_id)->firstWhere('id', $subscription->id)->home_page_used;
    }

    public function test_t_c_e4_02_03_stopped_ad_frees_its_home_page_place(): void
    {
        $subscription = Subscription::factory()->active()->create(['ads_count' => 5, 'home_page_slots' => 5]);
        $category = Category::factory()->childOf(Category::factory()->create())->create();
        $ads = collect([1, 2, 3])->map(fn (int $position): Ad => Ad::factory()->live()->inSubscription($subscription, $position)->create(['show_on_home_page' => true, 'category_id' => $category->id]));
        $this->assertSame(3, $this->placesUsed($subscription));

        app(AdLifecycleService::class)->pause($subscription->user, $ads[0]->id);
        $ads[1]->update(['status' => AdStatus::Expired]);
        $ads[2]->update(['status' => AdStatus::Suspended]);

        $this->assertSame(0, $this->placesUsed($subscription));
        $this->assertFalse($ads[0]->fresh()->show_on_home_page, 'a resumed ad does not come back on the home page by itself');
    }
}
