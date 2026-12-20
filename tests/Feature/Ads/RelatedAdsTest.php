<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Ads\Models\Ad;
use Modules\Ads\Services\PublicAdService;
use Modules\Catalog\Models\Category;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;
use Tests\TestCase;

/**
 * Epic 8, E8-06 (TC-E8-06-01 to 06): `related_ads` on `GET /api/v1/ads/{ad}`.
 */
class RelatedAdsTest extends TestCase
{
    use RefreshDatabase;

    private int $place = 0;

    /**
     * A live ad under a running subscription (rights `related_ads` by default).
     *
     * @param  array<string, mixed>  $subscription
     * @param  array<string, mixed>  $attributes
     */
    private function related(Category $category, array $subscription = [], array $attributes = []): Ad
    {
        $subscription = Subscription::factory()->active()->create($subscription + ['related_ads' => true, 'ads_count' => 50]);

        return Ad::factory()->live()->inSubscription($subscription, ++$this->place)->create($attributes + ['category_id' => $category->id]);
    }

    /**
     * @return list<int>
     */
    private function relatedIds(Ad $viewed): array
    {
        return array_column($this->getJson("/api/v1/ads/{$viewed->id}")->assertOk()->json('data.related_ads'), 'id');
    }

    public function test_t_c_e8_06_01_related_ads_come_from_the_same_leaf_only(): void
    {
        $parent = Category::factory()->create();
        $leaf = Category::factory()->create(['parent_id' => $parent->id]);
        $other = Category::factory()->create(['parent_id' => $parent->id]);
        $viewed = Ad::factory()->live()->create(['category_id' => $leaf->id]);
        $same = $this->related($leaf);
        $this->related($other);
        $this->related($parent);

        $response = $this->getJson("/api/v1/ads/{$viewed->id}")->assertOk();

        $this->assertSame([$same->id], array_column($response->json('data.related_ads'), 'id'));
        $response->assertJsonStructure(['data' => ['related_ads' => [['id', 'path', 'title', 'price', 'image', 'area', 'governorate', 'published_at', 'is_featured', 'is_new']]]]);
    }

    public function test_t_c_e8_06_02_package_without_the_right_never_appears(): void
    {
        $category = Category::factory()->create();
        $viewed = Ad::factory()->live()->create(['category_id' => $category->id]);
        $this->related($category, ['related_ads' => false]);

        $this->assertSame([], $this->relatedIds($viewed));
    }

    public function test_t_c_e8_06_03_ended_subscription_disappears(): void
    {
        $category = Category::factory()->create();
        $viewed = Ad::factory()->live()->create(['category_id' => $category->id]);
        $ended = $this->related($category);
        $this->related($category, ['status' => SubscriptionStatus::Ended->value]);
        $this->assertSame([$ended->id], array_column($this->getJson("/api/v1/ads/{$viewed->id}")->json('data.related_ads'), 'id'));

        $ended->subscription->update(['ends_at' => now()->subMinute()]);

        $this->assertSame([], $this->relatedIds($viewed));
    }

    public function test_t_c_e8_06_04_free_ads_never_fill_the_gap(): void
    {
        $category = Category::factory()->create();
        $viewed = Ad::factory()->live()->create(['category_id' => $category->id]);
        Ad::factory()->live()->count(3)->create(['category_id' => $category->id]);
        $paid = $this->related($category);

        $this->assertSame([$paid->id], $this->relatedIds($viewed));
    }

    public function test_t_c_e8_06_05_viewed_ad_is_not_in_its_own_list(): void
    {
        $category = Category::factory()->create();
        $viewed = $this->related($category);
        $other = $this->related($category);

        $this->assertSame([$other->id], $this->relatedIds($viewed));
    }

    public function test_t_c_e8_06_06_at_most_6_and_the_pick_is_cached_for_10_minutes(): void
    {
        $category = Category::factory()->create();
        $viewed = Ad::factory()->live()->create(['category_id' => $category->id]);
        $ads = array_map(fn (): Ad => $this->related($category), range(1, 9));

        $first = $this->relatedIds($viewed);
        $picked = Cache::store('failover')->get(PublicAdService::RELATED_CACHE_KEY.'.'.$category->id);

        $this->assertCount(6, $first);
        $this->assertCount(7, $picked);
        $this->assertSame(600, PublicAdService::RELATED_CACHE_SECONDS);
        $this->assertEmpty(array_diff($first, $picked));
        $this->assertEmpty(array_diff($picked, array_column($ads, 'id')));

        $this->related($category);
        $this->assertSame($picked, Cache::store('failover')->get(PublicAdService::RELATED_CACHE_KEY.'.'.$category->id));
        $this->relatedIds($viewed);
        $this->assertSame($picked, Cache::store('failover')->get(PublicAdService::RELATED_CACHE_KEY.'.'.$category->id));
    }
}
