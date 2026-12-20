<?php

namespace Modules\Ads\Services;

use Illuminate\Support\Facades\DB;
use Modules\Ads\Jobs\ReindexAds;
use Modules\Ads\Models\Ad;
use Modules\Ads\Repositories\AdQueueRepository;
use Modules\Ads\Support\AdSearchDocument;
use Modules\Catalog\Repositories\CategoryRepository;
use Modules\Settings\Settings;

/**
 * The category-top queue (Epic 8 D1 to D4, D16). An ad is in its leaf category's queue only while it is live, visible and
 * under a running subscription (active and not ended, as Subscription::isRunning) whose package allows top of category. The ad's first entry ever takes first place; every
 * other entry goes to the end. The first ad keeps its place for `top_of_category_hours`, then `rotateDue()` moves it to the
 * end. The turn end is stored when the turn starts, so a changed setting applies from the next turn.
 */
class AdQueueService
{
    public function __construct(
        private AdQueueRepository $queue,
        private AdSearchDocument $document,
        private CategoryRepository $categories,
        private Settings $settings,
    ) {}

    /**
     * Brings the ad's queue place in line with its state after a save: enters, leaves, or changes queue on a move.
     */
    public function sync(Ad $ad): void
    {
        DB::transaction(function () use ($ad): void {
            $this->queue->refreshQueueColumns($ad);
            $ad->load('subscription');
            $touched = [];

            if ($ad->queue_category_id !== null && (! $this->isEligible($ad) || $ad->queue_category_id !== $ad->category_id)) {
                $touched[] = $ad->queue_category_id;
                $this->queue->leave($ad);
            }

            if ($ad->queue_category_id === null && $this->isEligible($ad)) {
                $this->queue->lockTurn($ad->category_id);
                $this->queue->enter($ad, $ad->queue_first_entered_at === null
                    ? ($this->queue->minPosition($ad->category_id) ?? 1) - 1
                    : ($this->queue->maxPosition($ad->category_id) ?? -1) + 1);
                $touched[] = $ad->category_id;
            }

            foreach (array_unique($touched) as $categoryId) {
                $this->settle($categoryId);
            }

            $touched === [] || ReindexAds::dispatch(adIds: [$ad->id]);
        });
    }

    /**
     * Syncs every ad of a subscription (its status changed: started, ended).
     */
    public function syncSubscription(int $subscriptionId): void
    {
        $this->syncAds($this->queue->adIdsInSubscription($subscriptionId));
    }

    /**
     * @param  list<int>  $adIds
     */
    public function syncAds(array $adIds): void
    {
        foreach ($adIds as $adId) {
            $ad = $this->queue->find($adId);
            $ad === null || $this->sync($ad);
        }
    }

    /**
     * Moves the first ad of each queue whose turn has ended to the end, starts the next turn and reindexes the queue.
     *
     * @return int how many queues rotated
     */
    public function rotateDue(): int
    {
        $rotated = 0;

        $this->syncAds($this->queue->endedAdIds());

        foreach ($this->queue->categoryIdsDue(now()) as $categoryId) {
            $rotated += (int) DB::transaction(function () use ($categoryId): bool {
                $turn = $this->queue->lockTurn($categoryId);

                if ($turn['turn_ends_at'] === null || $turn['turn_ends_at']->isFuture()) {
                    return false;
                }

                $rotating = $this->queue->rotatingAdIds($categoryId);

                if (count($rotating) > 1) {
                    $this->queue->moveToPosition($rotating[0], ($this->queue->maxPosition($categoryId) ?? 0) + 1);
                }

                $adIds = $this->queue->adIds($categoryId);

                $this->startTurn($categoryId, $this->queue->firstAdId($categoryId));
                $adIds === [] || ReindexAds::dispatch(adIds: $adIds);

                return true;
            });
        }

        return $rotated;
    }

    /**
     * A new first ad (or an emptied queue) starts a new turn.
     */
    private function settle(int $categoryId): void
    {
        $first = $this->queue->firstAdId($categoryId);

        if ($first !== $this->queue->lockTurn($categoryId)['first_ad_id']) {
            $this->startTurn($categoryId, $first);
        }
    }

    /**
     * After an Admin pin, unpin or reorder: a new first rotating ad takes over the turn that is running, it does not restart it.
     */
    public function continueTurn(int $categoryId): void
    {
        $first = $this->queue->firstAdId($categoryId);
        $turn = $this->queue->lockTurn($categoryId);

        if ($first === null || $turn['turn_ends_at'] === null) {
            $this->startTurn($categoryId, $first);
        } elseif ($first !== $turn['first_ad_id']) {
            $this->queue->setTurn($categoryId, $first, $turn['turn_started_at'], $turn['turn_ends_at']);
        }
    }

    private function startTurn(int $categoryId, ?int $firstAdId): void
    {
        $this->queue->setTurn($categoryId, $firstAdId, $firstAdId === null ? null : now(), $firstAdId === null ? null : now()->addHours((int) $this->settings->get('top_of_category_hours')));
    }

    private function isEligible(Ad $ad): bool
    {
        $subscription = $ad->subscription;

        return $subscription !== null
            && $subscription->isRunning()
            && $subscription->top_of_category
            && $this->document->shouldBeSearchable($ad)
            && ! $this->categories->hasChildren($ad->category);
    }
}
