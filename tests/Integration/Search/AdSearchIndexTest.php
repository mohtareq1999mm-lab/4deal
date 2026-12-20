<?php

namespace Tests\Integration\Search;

use App\Support\Mail\FailedJobAlertMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Meilisearch\Exceptions\ApiException;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Jobs\ReindexAds;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdFieldValue;
use Modules\Ads\Models\AdRevision;
use Modules\Ads\Repositories\AdRepository;
use Modules\Ads\Services\AdLifecycleService;
use Modules\Ads\Services\AdMoveService;
use Modules\Ads\Services\AdRetentionService;
use Modules\Ads\Services\AdReviewService;
use Modules\Ads\Services\SuspensionService;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\CategoryFieldOption;
use Modules\Catalog\Services\CategoryService;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Services\SubscriptionService;
use Modules\Subscriptions\Services\SubscriptionTickService;
use Tests\Support\UsesSearchEngine;
use Tests\TestCase;

/**
 * Epic 7, E7-01: the `ads` index mirrors the live ads. Runs against the real Meilisearch.
 */
class AdSearchIndexTest extends TestCase
{
    use RefreshDatabase, UsesSearchEngine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootSearchEngine();
    }

    protected function tearDown(): void
    {
        $this->tearDownSearchEngine();

        parent::tearDown();
    }

    private function leaf(?Category $parent = null): Category
    {
        return Category::factory()->childOf($parent ?? Category::factory()->create())->create();
    }

    private function area(): Location
    {
        return Location::factory()->areaOf(Location::factory()->create())->create();
    }

    public function test_t_c_e7_01_01_only_live_unexpired_visible_ads_are_indexed(): void
    {
        $live = Ad::factory()->live()->create(['category_id' => $this->leaf()->id]);

        Ad::factory()->pending()->create();
        Ad::factory()->paused()->create();
        Ad::factory()->rejected()->create();
        Ad::factory()->expired()->create();
        Ad::factory()->suspended()->create();
        Ad::factory()->live()->create(['expires_at' => now()->subHour()]);
        Ad::factory()->live()->create()->delete();
        Ad::factory()->live()->create(['category_id' => Category::factory()->hidden()->create()->id]);
        Ad::factory()->live()->create(['category_id' => $this->leaf(Category::factory()->hidden()->create())->id]);
        Ad::factory()->live()->create(['area_id' => Location::factory()->areaOf(Location::factory()->create())->hidden()->create()->id]);
        Ad::factory()->live()->create(['area_id' => Location::factory()->areaOf(Location::factory()->hidden()->create())->create()->id]);

        $this->assertSame([$live->id], $this->indexedAdIds());
    }

    public function test_the_document_holds_the_fields_of_d4_and_typed_values_can_be_filtered(): void
    {
        $governorate = Location::factory()->create();
        $area = Location::factory()->areaOf($governorate)->create();
        $main = Category::factory()->create();
        $leaf = $this->leaf($main);
        $ad = Ad::factory()->live()->create([
            'category_id' => $leaf->id,
            'area_id' => $area->id,
            'title' => 'شقة ٣ غرف للإيجار',
            'price' => 5000,
            'subscription_id' => null,
        ]);
        $number = CategoryField::factory()->ofType('number')->create(['category_id' => $leaf->id, 'is_filterable' => true]);
        $choice = CategoryField::factory()->ofType('single_choice')->create(['category_id' => $leaf->id, 'is_filterable' => true]);
        $option = CategoryFieldOption::factory()->create(['category_field_id' => $choice->id, 'name' => ['ar' => 'أحمر', 'en' => 'Red']]);
        $note = CategoryField::factory()->ofType('short_text')->create(['category_id' => $leaf->id]);
        AdFieldValue::query()->create(['ad_id' => $ad->id, 'category_field_id' => $number->id, 'value_number' => 4500]);
        AdFieldValue::query()->create(['ad_id' => $ad->id, 'category_field_id' => $choice->id, 'option_id' => $option->id]);
        AdFieldValue::query()->create(['ad_id' => $ad->id, 'category_field_id' => $note->id, 'value_text' => 'مُؤثثة']);
        ReindexAds::dispatchSync(adIds: [$ad->id]);

        $document = $this->indexedDocument($ad->id);

        $this->assertSame('شقه 3 غرف للايجار', $document['title']);
        $this->assertSame('مؤثثه', $document['fields_text']);
        $this->assertSame('احمر Red', $document['options_text']);
        $this->assertSame($leaf->id, $document['category_id']);
        $this->assertEqualsCanonicalizing([$leaf->id, $main->id], $document['category_ids']);
        $this->assertSame($area->id, $document['area_id']);
        $this->assertSame($governorate->id, $document['governorate_id']);
        $this->assertSame(5000, $document['price']);
        $this->assertSame($ad->published_at->timestamp, $document['published_at']);
        $this->assertSame($ad->expires_at->timestamp, $document['expires_at']);
        $this->assertFalse($document['is_featured']);
        $this->assertSame(2, $document['placement_rank']);
        $this->assertEquals(4500, $document['fields'][(string) $number->id]);
        $this->assertSame($option->id, $document['fields'][(string) $choice->id]);

        $index = $this->searchClient()->index($this->searchIndexName());
        $this->assertSame(1, $index->search('', ['filter' => "fields.{$number->id} >= 4000 AND fields.{$choice->id} = {$option->id}"])->getEstimatedTotalHits());
        $this->assertSame(0, $index->search('', ['filter' => "fields.{$number->id} > 4500"])->getEstimatedTotalHits());
    }

    public function test_t_c_e7_01_02_approve_edit_approve_pause_resume_expire_suspend_and_reinstate_update_the_index(): void
    {
        $admin = Admin::factory()->create();
        $ad = Ad::factory()->pending()->create(['category_id' => $this->leaf()->id]);
        $owner = $ad->user;
        $this->assertSame([], $this->indexedAdIds(), 'pending is not indexed');

        app(AdReviewService::class)->approve($admin, $ad->id);
        $this->assertSame([$ad->id], $this->indexedAdIds(), 'approve');

        AdRevision::factory()->create(['ad_id' => $ad->id, 'type' => 'edit', 'category_id' => $ad->category_id, 'payload' => [
            'title' => 'عنوان جديد', 'description' => 'وصف جديد', 'price' => 10, 'area_id' => $ad->area_id, 'phone' => $ad->phone, 'category_id' => $ad->category_id,
        ]]);
        app(AdReviewService::class)->approve($admin, $ad->id);
        $this->assertSame([$ad->id], $this->indexedAdIds(), 'edit approved: '.json_encode($ad->fresh()->only(['status', 'expires_at', 'title'])));
        $this->assertSame('عنوان جديد', $this->indexedDocument($ad->id)['title'], 'edit approved');

        app(AdLifecycleService::class)->pause($owner, $ad->id);
        $this->assertSame([], $this->indexedAdIds(), 'pause');

        app(AdLifecycleService::class)->resume($owner, $ad->id);
        $this->assertSame([$ad->id], $this->indexedAdIds(), 'resume');

        app(SuspensionService::class)->suspend($admin, $ad->id, 'محتوى مخالف', 'correction');
        $this->assertSame([], $this->indexedAdIds(), 'suspend');

        app(SuspensionService::class)->reinstate($admin, $ad->id);
        $this->assertSame([$ad->id], $this->indexedAdIds(), 'reinstate');

        // The date passes while the ad is still in the index; the daily job then expires it.
        Ad::withoutSyncingToSearch(fn () => $ad->fresh()->update(['expires_at' => now()->subMinute()]));
        $this->assertSame([$ad->id], $this->indexedAdIds(), 'still indexed until the expire job runs');

        app(AdRetentionService::class)->expire();
        $this->assertSame(AdStatus::Expired, $ad->fresh()->status);
        $this->assertSame([], $this->indexedAdIds(), 'expire');

        $this->stopRenewMoveRejectDeleteAndPurgeUpdateTheIndex($admin);
    }

    /**
     * The rest of TC-E7-01-02: the changes the ad's own save carries to the index (D5): stop, renew, move into a package,
     * reject, delete and purge.
     */
    private function stopRenewMoveRejectDeleteAndPurgeUpdateTheIndex(Admin $admin): void
    {
        $leaf = $this->leaf();
        app(LocationTree::class)->forget();

        $subscription = Subscription::factory()->active()->create(['ends_at' => now()->subMinute()]);
        $stopped = Ad::factory()->inSubscription($subscription, 1)->live()->create(['category_id' => $leaf->id]);
        $this->assertSame([$stopped->id], $this->indexedAdIds(), 'a paid ad is indexed');
        app(SubscriptionTickService::class)->run();
        $this->assertNotNull($stopped->fresh()->stopped_at);
        $this->assertSame([], $this->indexedAdIds(), 'stop (the subscription ended)');

        $renewable = Ad::factory()->expired()->create(['category_id' => $leaf->id, 'published_at' => now()->subMonths(2), 'expires_at' => now()->subMonth()]);
        $this->assertSame([], $this->indexedAdIds(), 'an expired ad is not indexed');
        $oldPublishedAt = $renewable->published_at->timestamp;
        app(AdLifecycleService::class)->renew($renewable->user, $renewable->id);
        $this->assertSame([$renewable->id], $this->indexedAdIds(), 'renew');
        $this->assertGreaterThan($oldPublishedAt, $this->indexedDocument($renewable->id)['published_at'], 'renew');

        $free = Ad::factory()->live()->create(['category_id' => $leaf->id]);
        app(LocationTree::class)->forget();
        $package = app(SubscriptionService::class)->grant($free->user, Package::factory()->create(['ads_count' => 2, 'period_days' => 30]), SubscriptionSource::AdminGift, now()->subDay(), now()->addDays(30));
        $this->assertFalse($this->indexedDocument($free->id)['is_featured']);
        app(AdLifecycleService::class)->moveToSubscription($free->user, $free->id, $package->id);
        $document = $this->indexedDocument($free->id);
        $this->assertTrue($document['is_featured'], 'move into a package');
        $this->assertSame($package->ends_at->timestamp, $document['expires_at'], 'move into a package');

        $pending = Ad::factory()->pending()->create(['category_id' => $leaf->id]);
        app(AdReviewService::class)->reject($admin, $pending->id, 'الصور غير واضحة');
        $this->assertNotContains($pending->id, $this->indexedAdIds(), 'reject of a pending ad');

        $edited = Ad::factory()->live()->create(['category_id' => $leaf->id, 'title' => 'العنوان الحالي']);
        AdRevision::factory()->create(['ad_id' => $edited->id, 'type' => 'edit', 'category_id' => $edited->category_id, 'payload' => [
            'title' => 'عنوان مرفوض', 'description' => 'وصف', 'price' => 10, 'area_id' => $edited->area_id, 'phone' => $edited->phone, 'category_id' => $edited->category_id,
        ]]);
        app(AdReviewService::class)->reject($admin, $edited->id, 'مخالف');
        $this->assertSame('العنوان الحالي', $this->indexedDocument($edited->id)['title'], 'a rejected edit never reaches the index');

        $doomed = Ad::factory()->live()->create(['category_id' => $leaf->id]);
        $this->assertContains($doomed->id, $this->indexedAdIds());
        app(AdRepository::class)->delete($doomed);
        $this->assertNotContains($doomed->id, $this->indexedAdIds(), 'delete');

        $this->searchClient()->index($this->searchIndexName())->addDocuments([['id' => $doomed->id, 'title' => 'stale']], 'id');
        $this->assertContains($doomed->id, $this->indexedAdIds());
        $doomed->forceFill(['deleted_at' => now()->subMonths(2)])->saveQuietly();
        $this->assertGreaterThanOrEqual(1, app(AdRetentionService::class)->purge());
        $this->assertNotContains($doomed->id, $this->indexedAdIds(), 'purge');
    }

    public function test_t_c_e7_01_03_admin_move_and_category_subtree_move_reindex_with_new_ancestors(): void
    {
        $admin = Admin::factory()->create();
        $mainA = Category::factory()->create();
        $leafA = $this->leaf($mainA);
        $mainB = Category::factory()->create();
        $leafB = $this->leaf($mainB);
        $ad = Ad::factory()->live()->create(['category_id' => $leafA->id]);
        $this->assertEqualsCanonicalizing([$leafA->id, $mainA->id], $this->indexedDocument($ad->id)['category_ids']);

        app(AdMoveService::class)->move($admin, $ad->id, $leafB->id);
        $this->assertEqualsCanonicalizing([$leafB->id, $mainB->id], $this->indexedDocument($ad->id)['category_ids'], 'admin move');

        $mainC = Category::factory()->create();
        app(CategoryService::class)->move($admin, $leafB, $mainC->id);
        $this->assertEqualsCanonicalizing([$leafB->id, $mainC->id], $this->indexedDocument($ad->id)['category_ids'], 'subtree move');
    }

    public function test_a_rename_of_a_category_an_area_or_an_option_reindexes_its_ads(): void
    {
        $leaf = $this->leaf();
        $ad = Ad::factory()->live()->create(['category_id' => $leaf->id]);
        $field = CategoryField::factory()->ofType('single_choice')->create(['category_id' => $leaf->id]);
        $option = CategoryFieldOption::factory()->create(['category_field_id' => $field->id, 'name' => ['ar' => 'أحمر']]);
        AdFieldValue::query()->create(['ad_id' => $ad->id, 'category_field_id' => $field->id, 'option_id' => $option->id]);
        ReindexAds::dispatchSync(adIds: [$ad->id]);
        $this->assertStringContainsString('احمر', $this->indexedDocument($ad->id)['options_text']);

        $lose = fn () => $this->searchClient()->index($this->searchIndexName())->deleteDocument($ad->id);

        $lose();
        $leaf->setTranslation('name', 'ar', 'اسم جديد')->save();
        $this->assertSame([$ad->id], $this->indexedAdIds(), 'category rename');

        $lose();
        $ad->area->setTranslation('name', 'ar', 'منطقة جديدة')->save();
        $this->assertSame([$ad->id], $this->indexedAdIds(), 'area rename');

        $lose();
        $option->setTranslation('name', 'ar', 'أزرق')->save();
        $this->assertSame([$ad->id], $this->indexedAdIds(), 'option rename');
        $this->assertStringContainsString('ازرق', $this->indexedDocument($ad->id)['options_text']);
    }

    public function test_t_c_e7_01_04_hiding_and_showing_a_category_or_area_removes_and_restores_its_ads(): void
    {
        $main = Category::factory()->create();
        $leaf = $this->leaf($main);
        $ad = Ad::factory()->live()->create(['category_id' => $leaf->id]);
        $this->assertSame([$ad->id], $this->indexedAdIds());

        $main->update(['hidden_at' => now()]);
        $this->assertSame([], $this->indexedAdIds(), 'hidden ancestor');
        $main->update(['hidden_at' => null]);
        $this->assertSame([$ad->id], $this->indexedAdIds(), 'shown again');

        $ad->area->update(['hidden_at' => now()]);
        $this->assertSame([], $this->indexedAdIds(), 'hidden area');
        $ad->area->update(['hidden_at' => null]);

        $governorate = Location::query()->find($ad->area->parent_id);
        $governorate->update(['hidden_at' => now()]);
        $this->assertSame([], $this->indexedAdIds(), 'hidden governorate');
        $governorate->update(['hidden_at' => null]);
        $this->assertSame([$ad->id], $this->indexedAdIds(), 'shown again');
    }

    public function test_t_c_e7_01_06_reindex_rebuilds_the_same_results_without_an_empty_index(): void
    {
        $leaf = $this->leaf();
        $ads = Ad::factory()->live()->count(3)->create(['category_id' => $leaf->id]);
        Ad::factory()->paused()->create();
        $before = $this->indexedAdIds();
        $this->assertSame($ads->pluck('id')->sort()->values()->all(), $before);

        $this->searchClient()->index($this->searchIndexName())->addDocuments([['id' => 999999, 'title' => 'stale']], 'id');
        $this->waitForSearch();
        $this->assertContains(999999, $this->indexedAdIds());
        $liveCounts = [];
        Ad::retrieved(function () use (&$liveCounts): void {
            $liveCounts[] = $this->searchClient()->index($this->searchIndexName())->stats()['numberOfDocuments'];
        });

        $this->assertSame(0, Artisan::call('ads:reindex'));

        $this->assertNotEmpty($liveCounts, 'the rebuild read the ads while the old index was in use');
        $this->assertSame(4, min($liveCounts), 'the old index was never empty during the rebuild');
        $this->assertSame($before, $this->indexedAdIds(), 'same results, stale document gone');
        $this->assertContains('fields', $this->searchClient()->index($this->searchIndexName())->getFilterableAttributes());
        $this->assertSame(404, $this->indexStatus($this->searchIndexName().'_rebuild'), 'the temporary index is removed');
    }

    private function indexStatus(string $uid): int
    {
        try {
            $this->searchClient()->getIndex($uid);

            return 200;
        } catch (ApiException $exception) {
            return $exception->httpStatus;
        }
    }

    public function test_t_c_e7_01_07_a_failed_index_update_is_retried_and_alerted(): void
    {
        Mail::fake();
        Config::set('queue.failed_alert_email', 'ops@example.test');
        $this->engineIsDown();
        $this->freezeTime();

        $ad = Ad::factory()->live()->create();
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertSame(5, unserialize(json_decode(DB::table('jobs')->value('payload'), true)['data']['command'])->tries);

        $delays = [];

        foreach (range(1, 5) as $attempt) {
            DB::table('jobs')->update(['available_at' => now()->subSecond()->timestamp, 'reserved_at' => null]);
            Artisan::call('queue:work', ['connection' => 'database', '--once' => true]);

            if ($attempt < 5) {
                $delays[] = (int) DB::table('jobs')->value('available_at') - now()->timestamp;
                $this->assertSame(0, DB::table('failed_jobs')->count(), "attempt {$attempt} is retried, not failed");
            }
        }

        $this->assertSame(1, DB::table('failed_jobs')->count(), 'the fifth failure lands in failed_jobs');
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame([10, 30, 120, 600], $delays, 'the backoff after each of the first four failures, in seconds');
        Mail::assertSent(FailedJobAlertMail::class, fn ($mail) => $mail->hasTo('ops@example.test'));

        $this->assertNotNull($ad->fresh());
    }

    public function test_t_c_e7_01_10_an_ad_save_succeeds_while_the_engine_is_down(): void
    {
        $this->engineIsDown('failover');

        $ad = Ad::factory()->live()->create();
        $ad->update(['title' => 'عنوان آخر']);

        $this->assertSame('عنوان آخر', $ad->fresh()->title);
        $this->assertGreaterThanOrEqual(1, DB::table('jobs')->count(), 'the update waits in the queue');

        $this->engineIsUp();
        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true]);

        $this->assertSame([$ad->id], $this->indexedAdIds(), 'the queued update is applied once the engine is back');
    }

    public function test_t_c_e7_05_06_review_counts_are_stored_on_the_ad_and_indexed(): void
    {
        $fresh = Ad::factory()->live()->create();
        $rated = Ad::factory()->live()->create(['good_review_count' => 7, 'rating_average' => 4.5]);

        $this->assertSame(0, $fresh->fresh()->good_review_count);
        $this->assertEquals(0, $fresh->fresh()->rating_average);
        $this->assertSame(7, $rated->fresh()->good_review_count);
        $this->assertEquals(4.5, $rated->fresh()->rating_average);

        $this->assertSame(0, $this->indexedDocument($fresh->id)['good_review_count']);
        $this->assertEquals(0, $this->indexedDocument($fresh->id)['rating_average']);
        $this->assertSame(7, $this->indexedDocument($rated->id)['good_review_count']);
        $this->assertEquals(4.5, $this->indexedDocument($rated->id)['rating_average']);
    }

    /**
     * `failover` is the real default (D5); Redis is made unreachable so it fails over to the database queue, whatever the machine runs.
     */
    private function engineIsDown(string $queue = 'database'): void
    {
        Config::set('queue.default', $queue);
        Config::set('database.redis.default.port', 1);
        $this->app->forgetInstance('redis');
        $this->app->forgetInstance('queue');
        $this->app->forgetInstance('queue.connection');
        $this->useSearchHost('http://127.0.0.1:1');
    }

    private function engineIsUp(): void
    {
        $this->useSearchHost($this->searchHost);
    }
}
