<?php

namespace Tests\Feature\Search;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ads\Models\Ad;
use Modules\Ads\Services\AdLifecycleService;
use Modules\Catalog\Models\Category;
use Modules\Locations\Services\LocationTree;
use Modules\Subscriptions\Models\Subscription;
use Tests\Support\UsesSearchEngine;
use Tests\TestCase;

/**
 * Epic 7, E7-04 category page order and E7-05 sorting on `GET /api/v1/ads`. Runs against the real Meilisearch.
 */
class SortingTest extends TestCase
{
    use RefreshDatabase, UsesSearchEngine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootSearchEngine();
        app(LocationTree::class)->forget();
    }

    protected function tearDown(): void
    {
        $this->tearDownSearchEngine();

        parent::tearDown();
    }

    private function leaf(): Category
    {
        return Category::factory()->childOf(Category::factory()->create())->create();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<int>
     */
    private function ids(array $query): array
    {
        $this->waitForSearch();

        return $this->getJson('/api/v1/ads?'.http_build_query($query))->assertOk()->json('data.*.id') ?? [];
    }

    /**
     * Epic 8 sets the rank; until then the test writes it straight into the index.
     */
    private function setRank(Ad $ad, int $rank): void
    {
        $this->waitForSearch();
        $this->searchClient()->index($this->searchIndexName())->updateDocuments([['id' => $ad->id, 'placement_rank' => $rank]]);
    }

    public function test_t_c_e7_04_01_category_page_orders_by_placement_rank_then_newest(): void
    {
        $leaf = $this->leaf();
        $freeNew = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subHour()]);
        $freeOld = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subDays(2)]);
        $queued = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subDays(5)]);
        $pinned = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subDays(9)]);
        $this->setRank($queued, 1);
        $this->setRank($pinned, 0);

        $this->assertSame([$pinned->id, $queued->id, $freeNew->id, $freeOld->id], $this->ids(['category' => $leaf->id]));
        $this->assertSame([$pinned->id, $queued->id, $freeNew->id, $freeOld->id], $this->ids(['category' => $leaf->id, 'sort' => 'category']));
    }

    public function test_t_c_e7_04_02_without_epic_8_the_category_page_is_newest_first(): void
    {
        $leaf = $this->leaf();
        $old = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subDays(4)]);
        $new = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subHour()]);
        $middle = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subDays(2)]);

        $this->assertSame([$new->id, $middle->id, $old->id], $this->ids(['category' => $leaf->id]));
    }

    public function test_t_c_e7_04_03_keyword_search_ignores_the_placement_rank(): void
    {
        $leaf = $this->leaf();
        $weakMatch = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'اعلان مميز', 'description' => 'سيارة تويوتا بحالة ممتازة']);
        $strongMatch = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'سيارة تويوتا كورولا', 'description' => 'فابريكا']);
        $this->setRank($weakMatch, 0);

        $this->assertSame([$strongMatch->id, $weakMatch->id], $this->ids(['q' => 'سيارة تويوتا']));
    }

    public function test_t_c_e7_04_04_hidden_category_page_answers_422(): void
    {
        $hidden = Category::factory()->hidden()->create();
        $underHidden = Category::factory()->childOf($hidden)->create();
        $this->waitForSearch();

        foreach ([$hidden, $underHidden] as $category) {
            $this->getJson('/api/v1/ads?category='.$category->id)
                ->assertStatus(422)
                ->assertJsonPath('code', 'validation.failed')
                ->assertJsonStructure(['errors' => ['category']]);
        }
    }

    public function test_t_c_e7_05_01_one_five_star_review_does_not_beat_many_good_reviews_and_ties_use_the_average(): void
    {
        $leaf = $this->leaf();
        $one = Ad::factory()->live()->create(['category_id' => $leaf->id, 'good_review_count' => 1, 'rating_average' => 5.0, 'published_at' => now()->subDays(1)]);
        $many = Ad::factory()->live()->create(['category_id' => $leaf->id, 'good_review_count' => 8, 'rating_average' => 4.1, 'published_at' => now()->subDays(2)]);
        $tieHigh = Ad::factory()->live()->create(['category_id' => $leaf->id, 'good_review_count' => 3, 'rating_average' => 4.8, 'published_at' => now()->subDays(3)]);
        $tieLow = Ad::factory()->live()->create(['category_id' => $leaf->id, 'good_review_count' => 3, 'rating_average' => 4.2, 'published_at' => now()->subHours(1)]);
        $none = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subHours(2)]);
        $none2 = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subHours(3)]);

        $this->assertSame(
            [$many->id, $tieHigh->id, $tieLow->id, $one->id, $none->id, $none2->id],
            $this->ids(['sort' => 'good_reviews']),
        );
    }

    public function test_t_c_e7_05_02_ads_without_a_price_come_last_in_both_price_sorts(): void
    {
        $leaf = $this->leaf();
        $cheap = Ad::factory()->live()->create(['category_id' => $leaf->id, 'price' => 100]);
        $dear = Ad::factory()->live()->create(['category_id' => $leaf->id, 'price' => 900]);
        $free = Ad::factory()->live()->create(['category_id' => $leaf->id, 'price' => null]);

        $this->assertSame([$cheap->id, $dear->id, $free->id], $this->ids(['sort' => 'price_asc']));
        $this->assertSame([$dear->id, $cheap->id, $free->id], $this->ids(['sort' => 'price_desc']));
    }

    public function test_t_c_e7_05_03_featured_first_then_newest(): void
    {
        $leaf = $this->leaf();
        $subscription = Subscription::factory()->create();
        $plainNew = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subHour()]);
        $paidOld = Ad::factory()->inSubscription($subscription, 1)->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subDays(5)]);
        $paidNew = Ad::factory()->inSubscription($subscription, 2)->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subDays(1)]);
        $plainOld = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subDays(3)]);

        $this->assertSame([$paidNew->id, $paidOld->id, $plainNew->id, $plainOld->id], $this->ids(['sort' => 'featured']));
    }

    public function test_t_c_e7_05_04_newest_follows_published_at_including_renewals(): void
    {
        $leaf = $this->leaf();
        $first = Ad::factory()->expired()->create(['category_id' => $leaf->id, 'published_at' => now()->subMonths(2), 'expires_at' => now()->subMonth()]);
        $second = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subDays(2)]);
        $this->setRank($second, 0);
        app(LocationTree::class)->forget();

        $this->assertSame([$second->id], $this->ids(['sort' => 'newest']), 'the expired ad is not listed');

        app(AdLifecycleService::class)->renew($first->user, $first->id);

        $this->assertSame([$first->id, $second->id], $this->ids(['sort' => 'newest']));
    }

    public function test_t_c_e7_05_05_unknown_sort_answers_422(): void
    {
        $this->waitForSearch();

        $this->getJson('/api/v1/ads?sort=cheapest')
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation.failed')
            ->assertJsonStructure(['errors' => ['sort']]);
    }
}
