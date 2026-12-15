<?php

namespace Modules\Ads\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Ads\Services\AdRetentionService;

#[Signature('ads:purge')]
#[Description('Permanently remove ads deleted more than one month ago, with their values, revisions, contact events and files.')]
class PurgeAdsCommand extends Command
{
    public function handle(AdRetentionService $retention): int
    {
        $this->info($retention->purge().' ads purged.');

        return self::SUCCESS;
    }
}
