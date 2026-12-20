<?php

namespace Modules\Ads\Services;

use Illuminate\Database\Eloquent\Collection;
use Meilisearch\Client;
use Meilisearch\Exceptions\ApiException;
use Modules\Ads\Models\Ad;
use Modules\Ads\Repositories\AdSearchRepository;
use Modules\Ads\Support\AdSearchDocument;
use Modules\Catalog\Repositories\CategoryRepository;

/**
 * Keeps the `ads` search index in step with the database (Epic 7 D5) and rebuilds it (`ads:reindex`).
 */
class AdSearchIndexService
{
    private const CHUNK = 500;

    private const TASK_TIMEOUT_MS = 300000;

    public function __construct(
        private AdSearchRepository $ads,
        private CategoryRepository $categories,
        private Client $client,
        private AdQueueService $queues,
    ) {}

    /**
     * Puts each ad in the index when it may be there, takes it out when it may not (hidden, expired, no longer live).
     *
     * @param  list<int>  $adIds
     */
    public function reindexAds(array $adIds): void
    {
        foreach (array_chunk(array_values(array_unique($adIds)), self::CHUNK) as $chunk) {
            [$searchable, $other] = $this->ads->findManyForIndex($chunk)->partition(fn (Ad $ad): bool => $ad->shouldBeSearchable());

            $searchable->first()?->searchableUsing()->update($searchable);
            $other->first()?->searchableUsing()->delete($other);
        }
    }

    /**
     * Stores the review numbers the Reviews module recomputed for the ad (Epic 9 D9) and reindexes it, so the
     * `good_reviews` sort follows them. The only way another module writes these `ads` columns.
     *
     * @param  array{review_count: int, good_review_count: int, rating_average: float}  $numbers
     */
    public function storeReviewNumbers(int $adId, array $numbers): void
    {
        $this->ads->storeReviewNumbers($adId, $numbers);
        $this->reindexAds([$adId]);
    }

    /**
     * @param  list<int>  $categoryRootIds  Each category and every category below it.
     */
    public function reindexCategorySubtrees(array $categoryRootIds): void
    {
        $ids = $categoryRootIds;
        $level = $categoryRootIds;

        while ($level !== []) {
            $level = array_values(array_diff($this->categories->childIds($level), $ids));
            $ids = [...$ids, ...$level];
        }

        $this->syncQueueAndReindex($this->ads->liveIdsInCategories($ids));
    }

    /**
     * @param  list<int>  $locationIds  Areas, or governorates (which include their areas).
     */
    public function reindexLocations(array $locationIds): void
    {
        $this->syncQueueAndReindex($this->ads->liveIdsInLocations($locationIds));
    }

    /**
     * A hidden or shown category or area changes who may be in a category-top queue (Epic 8 D1), so the queue follows first.
     *
     * @param  list<int>  $adIds
     */
    private function syncQueueAndReindex(array $adIds): void
    {
        $this->queues->syncAds($adIds);
        $this->reindexAds($adIds);
    }

    /**
     * @param  list<int>  $optionIds
     */
    public function reindexOptions(array $optionIds): void
    {
        $this->reindexAds($this->ads->liveIdsWithOptions($optionIds));
    }

    /**
     * Builds a fresh index from the database and swaps it in, so search is never empty meanwhile (D5).
     * shortcut: an ad saved while the rebuild runs is written to the old index and lost at the swap; rerun the
     * command or wait for the ad's next save. Upgrade by replaying the changes made since the rebuild started.
     *
     * @return int the number of ads indexed
     */
    public function rebuild(): int
    {
        $live = $this->indexName();
        $fresh = $live.'_rebuild';
        $settings = config('scout.meilisearch.index-settings.ads', []);

        $this->ensureIndex($live, $settings);
        $this->dropIndex($fresh);
        $this->wait($this->client->createIndex($fresh, ['primaryKey' => 'id']));
        $this->wait($this->client->index($fresh)->updateSettings($settings));

        $document = new AdSearchDocument(memoize: true);
        $tasks = [];
        $count = 0;

        $this->ads->eachLiveChunk(self::CHUNK, function (Collection $ads) use ($document, $fresh, &$tasks, &$count): void {
            $documents = $ads->filter(fn (Ad $ad): bool => $document->shouldBeSearchable($ad))
                ->map(fn (Ad $ad): array => $document->toArray($ad))->values()->all();

            if ($documents !== []) {
                $tasks[] = $this->client->index($fresh)->addDocuments($documents, 'id');
                $count += count($documents);
            }
        });

        array_map($this->wait(...), $tasks);

        $this->wait($this->client->swapIndexes([[$live, $fresh]]));
        $this->dropIndex($fresh);

        return $count;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function ensureIndex(string $name, array $settings): void
    {
        try {
            $this->client->getIndex($name);
        } catch (ApiException $exception) {
            if ($exception->httpStatus !== 404) {
                throw $exception;
            }

            $this->wait($this->client->createIndex($name, ['primaryKey' => 'id']));
            $this->wait($this->client->index($name)->updateSettings($settings));
        }
    }

    private function dropIndex(string $name): void
    {
        try {
            $this->wait($this->client->deleteIndex($name));
        } catch (ApiException $exception) {
            if ($exception->httpStatus !== 404) {
                throw $exception;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $task
     */
    private function wait(array $task): void
    {
        $finished = $this->client->waitForTask($task['taskUid'], self::TASK_TIMEOUT_MS);

        if (($finished['status'] ?? null) === 'failed' && ($finished['error']['code'] ?? null) !== 'index_not_found') {
            throw new \RuntimeException('Search task failed: '.json_encode($finished['error'] ?? $finished));
        }
    }

    private function indexName(): string
    {
        return config('scout.prefix').'ads';
    }
}
