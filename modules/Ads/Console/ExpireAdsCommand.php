<?php

namespace Modules\Ads\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Ads\Services\AdRetentionService;

#[Signature('ads:expire')]
#[Description('Move live and paused ads past their expiry date to expired. A pause does not stop the clock.')]
class ExpireAdsCommand extends Command
{
    public function handle(AdRetentionService $retention): int
    {
        $this->info($retention->expire().' ads expired.');

        return self::SUCCESS;
    }
}
