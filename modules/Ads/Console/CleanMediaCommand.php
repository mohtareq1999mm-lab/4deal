<?php

namespace Modules\Ads\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Ads\Services\MediaCleanupService;

#[Signature('ads:clean-media')]
#[Description('Delete unattached uploads older than 24 hours and files of closed revisions older than 7 days. Never touches a file a live ad or an open revision uses.')]
class CleanMediaCommand extends Command
{
    public function handle(MediaCleanupService $cleanup): int
    {
        ['deleted' => $deleted, 'kept' => $kept] = $cleanup->clean();

        $this->info("$deleted uploads deleted, $kept kept because they are still referenced.");

        return self::SUCCESS;
    }
}
