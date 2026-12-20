<?php

namespace Modules\Ads\Console;

use Illuminate\Console\Command;
use Modules\Ads\Services\AdSearchIndexService;

class ReindexAdsCommand extends Command
{
    protected $signature = 'ads:reindex';

    protected $description = 'Rebuild the whole search index from the database into a fresh index and swap it in (search stays up meanwhile)';

    public function handle(AdSearchIndexService $index): int
    {
        $count = $index->rebuild();

        $this->info("Reindexed {$count} ads.");

        return self::SUCCESS;
    }
}
