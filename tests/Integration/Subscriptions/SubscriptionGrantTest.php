<?php

namespace Tests\Integration\Subscriptions;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Modules\Catalog\Models\Category;
use Modules\Identity\Models\User;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Services\SubscriptionService;
use Tests\TestCase;

class SubscriptionGrantTest extends TestCase
{
    use RefreshDatabase;

    private function package(): Package
    {
        return Package::factory()->create([
            'ads_count' => 20,
            'period_days' => 30,
            'price' => 500,
            'home_page_slots' => 3,
            'top_of_category' => true,
            'related_ads' => true,
            'unlocked_category_ids' => [Category::factory()->create()->id],
            'max_images_per_ad' => 8,
            'max_videos_per_ad' => 1,
            'ad_limits' => [['ad_number' => 1, 'max_images_per_ad' => 10, 'max_videos_per_ad' => 2]],
        ]);
    }

    public function test_t_c_e4_04_01_grant_creates_an_approved_subscription_with_copied_values(): void
    {
        $user = User::factory()->create();
        $package = $this->package();

        $subscription = app(SubscriptionService::class)->grant($user, $package, SubscriptionSource::Purchase);

        $this->assertSame(SubscriptionStatus::Approved, $subscription->status);
        $this->assertSame(SubscriptionSource::Purchase, $subscription->source);
        $this->assertNull($subscription->starts_at);
        $this->assertNull($subscription->ends_at);
        $this->assertSame($user->id, $subscription->user_id);
        $this->assertSame($package->id, $subscription->package_id);
        $this->assertSame($package->getTranslations('name'), $subscription->name);
        $this->assertSame([500, 20, 30, 3, true, true, 8, 1], [$subscription->price, $subscription->ads_count, $subscription->period_days, $subscription->home_page_slots, $subscription->top_of_category, $subscription->related_ads, $subscription->max_images_per_ad, $subscription->max_videos_per_ad]);
        $this->assertEquals($package->unlocked_category_ids, $subscription->unlocked_category_ids);
        $this->assertEquals($package->ad_limits, $subscription->ad_limits);
    }

    public function test_t_c_e4_07_02_gift_is_approved_before_start_and_active_from_it(): void
    {
        $service = app(SubscriptionService::class);
        $user = User::factory()->create();
        $package = $this->package();

        $future = $service->grant($user, $package, SubscriptionSource::AdminGift, now()->addDays(3), now()->addDays(33));
        $started = $service->grant($user, $package, SubscriptionSource::AdminGift, now()->subHour(), now()->addDays(30));

        $this->assertSame(SubscriptionStatus::Approved, $future->status);
        $this->assertSame(SubscriptionStatus::Active, $started->status);
        $this->assertInstanceOf(Carbon::class, $future->starts_at);
    }

    public function test_a_gift_without_both_dates_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(SubscriptionService::class)->grant(User::factory()->create(), $this->package(), SubscriptionSource::AdminGift, now());
    }
}
