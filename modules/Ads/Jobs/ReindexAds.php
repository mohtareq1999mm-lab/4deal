<?php

namespace Modules\Ads\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Ads\Services\AdSearchIndexService;

/**
 * Reindexes the ads a change reaches that the ad's own save does not (Epic 7 D5): an edit approved, an Admin move, a
 * category subtree move, a category, area or option renamed, hidden or shown. 5 tries with a growing backoff; a final
 * failure lands in `failed_jobs` and sends the failed-job alert.
 */
class ReindexAds implements ShouldQueue, ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries;

    /** @var list<int> */
    public array $backoff;

    /**
     * @param  list<int>  $adIds
     * @param  list<int>  $categoryRootIds  Ads in each category and every category below it.
     * @param  list<int>  $locationIds  Ads in each area, or in the areas of each governorate.
     * @param  list<int>  $optionIds  Ads that hold the option.
     */
    public function __construct(
        public array $adIds = [],
        public array $categoryRootIds = [],
        public array $locationIds = [],
        public array $optionIds = [],
    ) {
        $this->tries = (int) config('scout.jobs.tries');
        $this->backoff = (array) config('scout.jobs.backoff');
    }

    public function handle(AdSearchIndexService $index): void
    {
        $index->reindexAds($this->adIds);
        $this->categoryRootIds === [] || $index->reindexCategorySubtrees($this->categoryRootIds);
        $this->locationIds === [] || $index->reindexLocations($this->locationIds);
        $this->optionIds === [] || $index->reindexOptions($this->optionIds);
    }
}
