<?php

namespace Tests\Feature\Search;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdRevision;
use Modules\Ads\Services\AdRevisionService;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use Modules\Locations\Services\LocationTree;
use Modules\Settings\Settings;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;
use Tests\Support\UsesSearchEngine;
use Tests\TestCase;

/**
 * Epic 8, E8-01 the category-top queue: who is in it, who is first, the rotation job, and the order on the leaf
 * category page. Runs against the real Meilisearch.
 */
class CategoryQueueTest extends TestCase
{
    use RefreshDatabase, UsesSearchEngine;

    private int $place = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootSearchEngine();
        app(LocationTree::class)->forget();
        app(CategoryTree::class)->forget();
    }

    protected function tearDown(): void
    {
        $this->tearDownSearchEngine();

        parent::tearDown();
    }

    private function leaf(?Category $parent = null): Category
    {
        app(CategoryTree::class)->forget();

        return Category::factory()->childOf($parent ?? Category::factory()->create())->create();
    }

    private function subscription(bool $topOfCategory = true, SubscriptionStatus $status = SubscriptionStatus::Active): Subscription
    {
        return Subscription::factory()->active()->create(['top_of_category' => $topOfCategory, 'status' => $status]);
    }

    private function paidAd(Category $leaf, ?Subscription $subscription = null, AdStatus $status = AdStatus::Live): Ad
    {
        return Ad::factory()->inSubscription($subscription ?? $this->subscription(), ++$this->place)->live()
            ->create(['category_id' => $leaf->id, 'status' => $status, 'published_at' => now()->subDays(20 - $this->place)]);
    }

    /**
     * @return list<int> the ads in the leaf's queue, first place first
     */
    private function queue(Category $leaf): array
    {
        return Ad::query()->where('queue_category_id', $leaf->id)->orderBy('queue_position')->pluck('id')->all();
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

    private function turnEndsAt(Category $leaf): Carbon
    {
        return Carbon::parse(DB::table('category_queues')->where('category_id', $leaf->id)->value('turn_ends_at'));
    }

    public function test_t_c_e8_01_01_only_live_paid_ads_with_the_right_enter_the_queue(): void
    {
        $leaf = $this->leaf();
        $paid = $this->paidAd($leaf);
        $free = Ad::factory()->live()->create(['category_id' => $leaf->id]);
        $withoutRight = $this->paidAd($leaf, $this->subscription(topOfCategory: false));
        $notStarted = $this->paidAd($leaf, $this->subscription(status: SubscriptionStatus::Approved));
        $pending = Ad::factory()->inSubscription($this->subscription(), 90)->create(['category_id' => $leaf->id]);

        $this->assertSame([$paid->id], $this->queue($leaf));
        $this->assertNull($free->refresh()->queue_category_id);
        $this->assertNull($withoutRight->refresh()->queue_category_id);
        $this->assertNull($notStarted->refresh()->queue_category_id);
        $this->assertNull($pending->refresh()->queue_category_id);

        $document = $this->indexedDocument($paid->id);
        $this->assertSame(1, $document['placement_rank']);
        $this->assertSame($paid->refresh()->queue_position, $document['placement_order']);
        $this->assertSame(2, $this->indexedDocument($free->id)['placement_rank']);
    }

    public function test_t_c_e8_01_02_paused_suspended_hidden_or_stopped_ads_leave_the_queue(): void
    {
        $leaf = $this->leaf();
        $paused = $this->paidAd($leaf);
        $suspended = $this->paidAd($leaf);
        $hiddenOne = $this->paidAd($this->leaf());
        $stopped = $this->paidAd($leaf);
        $kept = $this->paidAd($leaf);
        $this->assertCount(4, $this->queue($leaf));

        $paused->update(['status' => AdStatus::Paused]);
        $suspended->update(['status' => AdStatus::Suspended, 'status_before_suspension' => AdStatus::Live]);
        $stopped->update(['status' => AdStatus::Expired, 'stopped_at' => now()]);
        $hiddenOne->category->update(['hidden_at' => now()]);

        $this->assertSame([$kept->id], $this->queue($leaf));
        $this->assertNull($hiddenOne->refresh()->queue_category_id);
        $this->assertSame(1, $this->indexedDocument($kept->id)['placement_rank']);
        $this->assertSame([$kept->id], $this->ids(['category' => $leaf->id]));
    }

    public function test_t_c_e8_01_03_first_entry_takes_first_place_and_displaced_ad_is_second(): void
    {
        $leaf = $this->leaf();
        $first = $this->paidAd($leaf);
        $this->assertSame([$first->id], $this->queue($leaf));
        $this->travel(5)->hours();

        $second = $this->paidAd($leaf);

        $this->assertSame([$second->id, $first->id], $this->queue($leaf));
        $this->assertSame([$second->id, $first->id], $this->ids(['category' => $leaf->id, 'sort' => 'category']));
        $this->assertEqualsWithDelta(now()->addHours(24)->timestamp, $this->turnEndsAt($leaf)->timestamp, 5, 'the new first ad starts a full turn');
    }

    public function test_t_c_e8_01_04_returning_ad_enters_at_the_end(): void
    {
        $leaf = $this->leaf();
        $a = $this->paidAd($leaf);
        $b = $this->paidAd($leaf);
        $c = $this->paidAd($leaf);
        $this->assertSame([$c->id, $b->id, $a->id], $this->queue($leaf));

        $c->update(['status' => AdStatus::Paused]);
        $this->assertSame([$b->id, $a->id], $this->queue($leaf));
        $c->update(['status' => AdStatus::Live]);

        $this->assertSame([$b->id, $a->id, $c->id], $this->queue($leaf));
        $this->assertSame([$b->id, $a->id, $c->id], $this->ids(['category' => $leaf->id]));
    }

    public function test_t_c_e8_01_05_free_ad_moved_into_a_package_takes_first_place_once(): void
    {
        $leaf = $this->leaf();
        $a = $this->paidAd($leaf);
        $free = Ad::factory()->live()->create(['category_id' => $leaf->id]);
        $subscription = $this->subscription();

        $free->update(['source' => 'subscription', 'subscription_id' => $subscription->id, 'subscription_position' => 1]);

        $this->assertSame([$free->id, $a->id], $this->queue($leaf));

        $free->update(['status' => AdStatus::Paused]);
        $free->update(['status' => AdStatus::Live]);

        $this->assertSame([$a->id, $free->id], $this->queue($leaf));
    }

    public function test_t_c_e8_01_06_ad_moved_to_another_leaf_or_replacement_enters_at_the_end(): void
    {
        $leaf = $this->leaf();
        $other = $this->leaf();
        $a = $this->paidAd($leaf);
        $b = $this->paidAd($leaf);
        $x = $this->paidAd($other);
        $y = $this->paidAd($other);

        $b->update(['category_id' => $other->id]);

        $this->assertSame([$a->id], $this->queue($leaf));
        $this->assertSame([$y->id, $x->id, $b->id], $this->queue($other));

        $revision = AdRevision::factory()->create(['ad_id' => $y->id, 'type' => 'replace', 'payload' => ['category_id' => $other->id, 'title' => 'بديل', 'description' => 'وصف', 'area_id' => $y->area_id]]);
        $replacement = app(AdRevisionService::class)->approve(Admin::factory()->create(), $y, $revision)['ad'];

        $this->assertSame([$x->id, $b->id, $replacement->id], $this->queue($other));
        $this->assertNull($y->refresh()->queue_category_id);
    }

    public function test_t_c_e8_01_07_rotation_job_moves_the_first_ad_after_its_hours(): void
    {
        $leaf = $this->leaf();
        $a = $this->paidAd($leaf);
        $b = $this->paidAd($leaf);
        $c = $this->paidAd($leaf);

        $this->travel(23)->hours();
        $this->artisan('ads:rotate-queues')->assertSuccessful();
        $this->assertSame([$c->id, $b->id, $a->id], $this->queue($leaf));

        $this->travel(2)->hours();
        $this->artisan('ads:rotate-queues')->assertSuccessful();

        $this->assertSame([$b->id, $a->id, $c->id], $this->queue($leaf));
        $this->assertSame([$b->id, $a->id, $c->id], $this->ids(['category' => $leaf->id]));
        $this->assertEqualsWithDelta(now()->addHours(24)->timestamp, $this->turnEndsAt($leaf)->timestamp, 5);

        $this->artisan('ads:rotate-queues')->assertSuccessful();
        $this->assertSame([$b->id, $a->id, $c->id], $this->queue($leaf), 'a second run in the same turn does nothing');
        $this->artisan('schedule:list')->expectsOutputToContain('ads:rotate-queues')->assertSuccessful();
    }

    public function test_t_c_e8_01_08_changed_turn_length_applies_from_the_next_turn(): void
    {
        $leaf = $this->leaf();
        $a = $this->paidAd($leaf);
        $b = $this->paidAd($leaf);
        app(Settings::class)->set('top_of_category_hours', 48);

        $this->travel(25)->hours();
        $this->artisan('ads:rotate-queues')->assertSuccessful();
        $this->assertSame([$a->id, $b->id], $this->queue($leaf), 'the running turn kept its 24 hours');
        $this->assertEqualsWithDelta(now()->addHours(48)->timestamp, $this->turnEndsAt($leaf)->timestamp, 5);

        $this->travel(30)->hours();
        $this->artisan('ads:rotate-queues')->assertSuccessful();
        $this->assertSame([$a->id, $b->id], $this->queue($leaf));

        $this->travel(19)->hours();
        $this->artisan('ads:rotate-queues')->assertSuccessful();
        $this->assertSame([$b->id, $a->id], $this->queue($leaf));
    }

    public function test_t_c_e8_01_09_many_ads_of_one_user_all_enter_the_queue(): void
    {
        $leaf = $this->leaf();
        $subscription = $this->subscription();
        $ads = array_map(fn () => $this->paidAd($leaf, $subscription), range(1, 6));

        $this->assertEqualsCanonicalizing(array_map(fn (Ad $ad): int => $ad->id, $ads), $this->queue($leaf));
        $this->assertCount(6, $this->ids(['category' => $leaf->id]));
    }

    public function test_t_c_e8_01_10_parent_category_page_is_newest_first_and_search_ignores_the_queue(): void
    {
        $parent = Category::factory()->create();
        $leaf = $this->leaf($parent);
        $sibling = $this->leaf($parent);
        $queued = $this->paidAd($leaf);
        $queued->update(['published_at' => now()->subDays(8), 'title' => 'سيارة تويوتا كورولا', 'description' => 'فابريكا']);
        $newestFree = Ad::factory()->live()->create(['category_id' => $sibling->id, 'published_at' => now()->subHour(), 'title' => 'اعلان مميز', 'description' => 'سيارة تويوتا بحالة ممتازة']);
        $middle = Ad::factory()->live()->create(['category_id' => $leaf->id, 'published_at' => now()->subDays(2)]);

        $this->assertSame([$newestFree->id, $middle->id, $queued->id], $this->ids(['category' => $parent->id]));
        $this->assertSame([$newestFree->id, $middle->id, $queued->id], $this->ids(['category' => $parent->id, 'sort' => 'category']));
        $this->assertSame([$queued->id, $middle->id], $this->ids(['category' => $leaf->id]));
        $this->assertSame([$queued->id, $newestFree->id], $this->ids(['q' => 'سيارة تويوتا']));
    }

    public function test_t_c_e8_01_11_ending_subscription_removes_its_ads_from_the_queue(): void
    {
        $leaf = $this->leaf();
        $subscription = $this->subscription();
        $a = $this->paidAd($leaf, $subscription);
        $b = $this->paidAd($leaf, $subscription);
        $other = $this->paidAd($leaf);
        $this->assertCount(3, $this->queue($leaf));

        $subscription->update(['ends_at' => now()->subMinute()]);
        $this->artisan('subscriptions:tick')->assertSuccessful();

        $this->assertSame([$other->id], $this->queue($leaf));
        $this->assertSame(AdStatus::Expired, $a->refresh()->status);
        $this->assertSame([$other->id], $this->ids(['category' => $leaf->id]));
        $this->assertNull($b->refresh()->queue_category_id);
    }

    public function test_t_c_e8_01_12_ad_returning_after_a_suspension_enters_at_the_end(): void
    {
        $leaf = $this->leaf();
        $a = $this->paidAd($leaf);
        $b = $this->paidAd($leaf);

        $b->update(['status' => AdStatus::Suspended, 'status_before_suspension' => AdStatus::Live]);
        $this->assertSame([$a->id], $this->queue($leaf));
        $b->update(['status' => AdStatus::Live, 'status_before_suspension' => null]);

        $this->assertSame([$a->id, $b->id], $this->queue($leaf));
    }

    public function test_t_c_e8_01_13_ad_returning_after_its_category_is_hidden_then_shown_enters_at_the_end(): void
    {
        $leaf = $this->leaf();
        $a = $this->paidAd($leaf);
        $b = $this->paidAd($leaf);

        $leaf->update(['hidden_at' => now()]);
        $this->assertSame([], $this->queue($leaf));
        $leaf->update(['hidden_at' => null]);

        $this->assertSame([$a->id, $b->id], $this->queue($leaf), 'both return in the order they had, none jumps to first');
        $this->assertSame([$a->id, $b->id], $this->ids(['category' => $leaf->id]));
    }

    public function test_t_c_e8_01_14_stopped_ad_returned_by_a_new_subscription_enters_at_the_end(): void
    {
        $leaf = $this->leaf();
        $a = $this->paidAd($leaf);
        $b = $this->paidAd($leaf);
        $this->assertSame([$b->id, $a->id], $this->queue($leaf));

        $b->update(['status' => AdStatus::Expired, 'stopped_at' => now()]);
        $this->assertSame([$a->id], $this->queue($leaf));
        $b->update(['status' => AdStatus::Live, 'stopped_at' => null, 'subscription_id' => $this->subscription()->id, 'subscription_position' => 1]);

        $this->assertSame([$a->id, $b->id], $this->queue($leaf));
    }

    public function test_t_c_e8_01_15_moved_paused_ad_gets_its_first_entry_when_the_owner_resumes_it(): void
    {
        $leaf = $this->leaf();
        $a = $this->paidAd($leaf);
        $free = Ad::factory()->live()->create(['category_id' => $leaf->id, 'status' => AdStatus::Paused]);

        $free->update(['source' => 'subscription', 'subscription_id' => $this->subscription()->id, 'subscription_position' => 1]);
        $this->assertSame([$a->id], $this->queue($leaf), 'paused: no entry yet');

        $free->update(['status' => AdStatus::Live]);

        $this->assertSame([$free->id, $a->id], $this->queue($leaf), 'the first entry takes first place');
    }

    public function test_t_c_e8_01_16_ad_whose_subscription_has_ended_is_not_queued_and_the_job_drops_it(): void
    {
        $leaf = $this->leaf();
        $a = $this->paidAd($leaf);
        $subscription = $this->subscription();
        $b = $this->paidAd($leaf, $subscription);
        $this->assertSame([$b->id, $a->id], $this->queue($leaf));

        $subscription->update(['ends_at' => now()->subMinute()]);
        $this->artisan('ads:rotate-queues')->assertSuccessful();

        $this->assertSame([$a->id], $this->queue($leaf), 'the job drops an ad whose subscription ended, still active until the tick');
        $this->assertNull($b->refresh()->queue_category_id);

        $late = $this->paidAd($leaf, $subscription);
        $this->assertNull($late->refresh()->queue_category_id, 'an ad of an ended subscription does not enter');
    }
}
