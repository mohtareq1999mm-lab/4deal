<?php

namespace Tests\Integration\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Admin\Models\Admin;
use Modules\Ads\Jobs\MoveAdBatch;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdMoveBatch;
use Modules\Ads\Notifications\AdMovedNotification;
use Modules\Ads\Notifications\AdMoveSummaryNotification;
use Modules\Ads\Services\AdMoveService;
use Modules\Audit\Models\AuditEntry;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryTree;
use Modules\Identity\Models\User;
use Tests\TestCase;

/**
 * TC-E3-07-10 and 11: the queued job that moves a batch of ads.
 */
class MoveAdBatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CategoryTree::class)->forget();
    }

    private function leaf(): Category
    {
        return Category::factory()->childOf(Category::factory()->create())->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function batch(array $attributes): AdMoveBatch
    {
        return AdMoveBatch::query()->create($attributes + ['admin_id' => Admin::factory()->create()->id, 'status' => 'queued']);
    }

    private function runJob(AdMoveBatch $batch): void
    {
        (new MoveAdBatch($batch->id))->handle(app(AdMoveService::class));
    }

    public function test_t_c_e3_07_10_batch_move_of_a_category_resolves_ads_at_run_time(): void
    {
        Notification::fake();
        $source = $this->leaf();
        $target = $this->leaf();
        $batch = $this->batch(['target_category_id' => $target->id, 'source_category_id' => $source->id]);

        $early = Ad::factory()->live()->create(['category_id' => $source->id]);
        $rejected = Ad::factory()->rejected()->create(['category_id' => $source->id]);
        $deleted = Ad::factory()->live()->create(['category_id' => $source->id]);
        $deleted->delete();
        $elsewhere = Ad::factory()->live()->create(['category_id' => $this->leaf()->id]);

        $this->runJob($batch);

        $batch->refresh();
        $this->assertSame('done', $batch->status);
        $this->assertSame([2, 2], [$batch->total, $batch->moved]);
        $this->assertSame([$target->id, $target->id], [$early->fresh()->category_id, $rejected->fresh()->category_id]);
        $this->assertSame($source->id, Ad::withTrashed()->find($deleted->id)->category_id);
        $this->assertNotSame($target->id, $elsewhere->fresh()->category_id);
        $this->assertNotNull($batch->started_at);
        $this->assertNotNull($batch->finished_at);

        $this->runJob($batch);
        $this->assertSame(2, $batch->fresh()->moved);
    }

    public function test_t_c_e3_07_11_batch_sends_one_summary_email_per_owner_and_audits_each_ad(): void
    {
        Notification::fake();
        $source = $this->leaf();
        $target = $this->leaf();
        [$first, $second] = [User::factory()->create(), User::factory()->create()];
        $ads = [
            Ad::factory()->live()->create(['category_id' => $source->id, 'user_id' => $first->id]),
            Ad::factory()->live()->create(['category_id' => $source->id, 'user_id' => $first->id]),
            Ad::factory()->live()->create(['category_id' => $source->id, 'user_id' => $second->id]),
        ];
        $batch = $this->batch(['target_category_id' => $target->id, 'ad_ids' => array_column($ads, 'id')]);

        $this->runJob($batch);

        $this->assertSame(3, AuditEntry::query()->where('event', 'ad.moved')->count());
        Notification::assertCount(2);
        Notification::assertSentTo($first, AdMoveSummaryNotification::class, fn (AdMoveSummaryNotification $notification): bool => $notification->count === 2);
        Notification::assertSentTo($second, AdMoveSummaryNotification::class, fn (AdMoveSummaryNotification $notification): bool => $notification->count === 1);
        Notification::assertNotSentTo($first, AdMovedNotification::class);
    }

    public function test_batch_checks_the_target_again_for_each_ad_and_lists_failures(): void
    {
        Notification::fake();
        $target = $this->leaf();
        $ad = Ad::factory()->live()->create(['category_id' => $this->leaf()->id]);
        $batch = $this->batch(['target_category_id' => $target->id, 'ad_ids' => [$ad->id]]);
        Category::factory()->childOf($target)->create();

        $this->runJob($batch);

        $batch->refresh();
        $this->assertSame('done', $batch->status);
        $this->assertSame(0, $batch->moved);
        $this->assertEquals([['ad_id' => $ad->id, 'code' => 'catalog.category_not_postable']], $batch->failures);
        Notification::assertNothingSent();
    }
}
