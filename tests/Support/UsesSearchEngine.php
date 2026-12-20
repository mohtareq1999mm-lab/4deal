<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Laravel\Scout\EngineManager;
use Meilisearch\Client;
use Meilisearch\Contracts\DocumentsQuery;
use Meilisearch\Contracts\TasksQuery;
use Meilisearch\Exceptions\ApiException;

/**
 * Runs a test against the real Meilisearch (docker compose up -d meilisearch; CI has a service) on its own
 * index prefix, so tests never touch development data. Scout jobs run inline (the test queue is sync).
 */
trait UsesSearchEngine
{
    protected string $searchPrefix = '';

    protected string $searchHost = '';

    protected function bootSearchEngine(): void
    {
        $this->searchPrefix = 'e7t_'.preg_replace('/\W/', '', (string) config('database.connections.mysql.database')).'_';

        $this->searchHost = (string) config('scout.meilisearch.host');
        Config::set('scout.driver', 'meilisearch');
        Config::set('scout.prefix', $this->searchPrefix);
        Config::set('scout.queue', true);
        Config::set('scout.after_commit', true);
        $this->app->forgetInstance(Client::class);
        $this->app->make(EngineManager::class)->forgetEngines();

        $this->dropSearchIndexes();

        // Scout creates a missing index without settings, so the test index gets them first (deploys run this too).
        Artisan::call('scout:sync-index-settings');
        $this->waitForSearch();
    }

    protected function tearDownSearchEngine(): void
    {
        $this->useSearchHost($this->searchHost);
        $this->dropSearchIndexes();
    }

    protected function useSearchHost(string $host): void
    {
        Config::set('scout.meilisearch.host', $host);
        $this->app->forgetInstance(Client::class);
        $this->app->make(EngineManager::class)->forgetEngines();
    }

    protected function searchClient(): Client
    {
        return $this->app->make(Client::class);
    }

    protected function searchIndexName(): string
    {
        return $this->searchPrefix.'ads';
    }

    protected function dropSearchIndexes(): void
    {
        foreach ([$this->searchIndexName(), $this->searchIndexName().'_rebuild'] as $uid) {
            try {
                $task = $this->searchClient()->deleteIndex($uid);
                $this->searchClient()->waitForTask($task['taskUid'], 30000);
            } catch (ApiException) {
            }
        }
    }

    /**
     * Meilisearch indexes in the background: wait until it has finished everything sent to the test indexes.
     */
    protected function waitForSearch(): void
    {
        $query = (new TasksQuery)->setStatuses(['enqueued', 'processing'])->setIndexUids([$this->searchIndexName(), $this->searchIndexName().'_rebuild']);
        $deadline = microtime(true) + 30;

        while ($this->searchClient()->getTasks($query)->getTotal() > 0 && microtime(true) < $deadline) {
            usleep(50000);
        }
    }

    /**
     * @return list<int>
     */
    protected function indexedAdIds(): array
    {
        $this->waitForSearch();

        try {
            $documents = $this->searchClient()->index($this->searchIndexName())->getDocuments((new DocumentsQuery)->setLimit(1000)->setFields(['id']))->getResults();
        } catch (\Exception $exception) {
            // The client wraps a missing index in a plain exception with a version hint.
            if (! ($exception instanceof ApiException) && ! ($exception->getPrevious() instanceof ApiException)) {
                throw $exception;
            }

            return [];
        }

        $ids = array_map(fn (array $document): int => (int) $document['id'], $documents);
        sort($ids);

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    protected function indexedDocument(int $adId): array
    {
        $this->waitForSearch();

        return $this->searchClient()->index($this->searchIndexName())->getDocument($adId);
    }
}
