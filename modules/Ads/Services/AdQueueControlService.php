<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Ads\Jobs\ReindexAds;
use Modules\Ads\Models\Ad;
use Modules\Ads\Repositories\AdQueueRepository;
use Modules\Audit\Actions\AuditLogger;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Repositories\CategoryRepository;
use Modules\Settings\Settings;

/**
 * The Admin's control of a leaf category's queue (Epic 8 D4 to D6): pin and unpin ads of the queue, reorder the pinned
 * block and the rotating queue. None of it restarts the turn that is running. Every change is audited with the old and
 * new order and the affected ads are reindexed.
 */
class AdQueueControlService
{
    public function __construct(
        private AdQueueRepository $queue,
        private AdQueueService $queues,
        private CategoryRepository $categories,
        private AuditLogger $audit,
        private Settings $settings,
    ) {}

    /**
     * @return array{category_id: int, pinned: Collection<int, Ad>, queue: Collection<int, Ad>, turn_started_at: CarbonInterface|null, turn_ends_at: CarbonInterface|null, turn_hours: int}
     */
    public function view(int $categoryId): array
    {
        $this->leaf($categoryId);
        $ads = $this->queue->queueAds($categoryId);
        $turn = DB::transaction(fn (): array => $this->queue->lockTurn($categoryId));

        return [
            'category_id' => $categoryId,
            'pinned' => $ads->whereNotNull('queue_pin_position')->sortBy('queue_pin_position')->values(),
            'queue' => $ads->whereNull('queue_pin_position')->values(),
            'turn_started_at' => $turn['turn_started_at'],
            'turn_ends_at' => $turn['turn_ends_at'],
            'turn_hours' => (int) $this->settings->get('top_of_category_hours'),
        ];
    }

    /**
     * Pins an ad of the queue at the end of the pinned block; an ad already pinned stays where it is.
     *
     * @throws ApiException 404 unknown category or ad; 409 `ads.invalid_state` when the ad is not in this queue
     */
    public function pin(Admin $actor, int $categoryId, int $adId): void
    {
        $this->change($actor, $categoryId, 'queue.pinned', function () use ($categoryId, $adId): array {
            $this->inQueue($categoryId, $adId);
            $pinned = $this->queue->pinnedAdIds($categoryId);

            if (! in_array($adId, $pinned, true)) {
                $this->queue->setPinPosition($adId, count($pinned) + 1);
            }

            return [$adId];
        });
    }

    /**
     * @throws ApiException 404 unknown category or ad; 409 `ads.invalid_state` when the ad is not in this queue
     */
    public function unpin(Admin $actor, int $categoryId, int $adId): void
    {
        $this->change($actor, $categoryId, 'queue.unpinned', function () use ($categoryId, $adId): array {
            $this->inQueue($categoryId, $adId);
            $this->queue->setPinPosition($adId, null);
            $this->renumberPins($categoryId);

            return [$adId];
        });
    }

    /**
     * Sets the order of the pinned block and of the rotating queue. Each list must hold exactly the ads now in it.
     *
     * @param  list<int>  $pinned
     * @param  list<int>  $queue
     *
     * @throws ApiException 404 unknown category; 409 `ads.invalid_state` when a list does not match the current queue
     */
    public function reorder(Admin $actor, int $categoryId, array $pinned, array $queue): void
    {
        $this->change($actor, $categoryId, 'queue.reordered', function () use ($categoryId, $pinned, $queue): array {
            $this->matches($pinned, $this->queue->pinnedAdIds($categoryId));
            $this->matches($queue, $this->queue->rotatingAdIds($categoryId));

            foreach ($pinned as $index => $adId) {
                $this->queue->setPinPosition($adId, $index + 1);
            }

            $this->queue->reorderRotating($queue);

            return [...$pinned, ...$queue];
        });
    }

    /**
     * Runs the change in a transaction under the category's turn lock, audits old and new order, keeps the turn and reindexes.
     *
     * @param  callable(): list<int>  $apply  returns the ads to reindex
     */
    private function change(Admin $actor, int $categoryId, string $action, callable $apply): void
    {
        $category = $this->leaf($categoryId);

        DB::transaction(function () use ($actor, $category, $categoryId, $action, $apply): void {
            $this->queue->lockTurn($categoryId);
            $old = $this->order($categoryId);
            $adIds = $apply();
            $this->queues->continueTurn($categoryId);
            $this->audit->log($action, $category, $old, $this->order($categoryId), actor: $actor);
            ReindexAds::dispatch(adIds: $adIds);
        });
    }

    /**
     * @return array{pinned_ads: list<int>, queue_order: list<int>}
     */
    private function order(int $categoryId): array
    {
        return ['pinned_ads' => $this->queue->pinnedAdIds($categoryId), 'queue_order' => $this->queue->rotatingAdIds($categoryId)];
    }

    private function renumberPins(int $categoryId): void
    {
        foreach ($this->queue->pinnedAdIds($categoryId) as $index => $adId) {
            $this->queue->setPinPosition($adId, $index + 1);
        }
    }

    private function leaf(int $categoryId): Category
    {
        $category = $this->categories->find($categoryId);

        return $category === null || $this->categories->hasChildren($category) ? throw new ApiException(ErrorCode::NotFound) : $category;
    }

    private function inQueue(int $categoryId, int $adId): void
    {
        $ad = $this->queue->find($adId) ?? throw new ApiException(ErrorCode::NotFound);

        (int) $ad->queue_category_id === $categoryId || throw new ApiException(ErrorCode::AdsInvalidState);
    }

    /**
     * @param  list<int>  $given
     * @param  list<int>  $current
     */
    private function matches(array $given, array $current): void
    {
        if (count($given) !== count(array_unique($given)) || array_diff($given, $current) !== [] || array_diff($current, $given) !== []) {
            throw new ApiException(ErrorCode::AdsInvalidState);
        }
    }
}
