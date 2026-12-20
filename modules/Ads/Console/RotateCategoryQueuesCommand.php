<?php

namespace Modules\Ads\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Ads\Services\AdQueueService;

#[Signature('ads:rotate-queues')]
#[Description('Move the first ad of each category-top queue to the end once its turn has run, and reindex that queue.')]
class RotateCategoryQueuesCommand extends Command
{
    public function handle(AdQueueService $queues): int
    {
        $this->info($queues->rotateDue().' queues rotated.');

        return self::SUCCESS;
    }
}
