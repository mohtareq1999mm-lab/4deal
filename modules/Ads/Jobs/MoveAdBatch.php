<?php

namespace Modules\Ads\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Ads\Services\AdMoveService;
use Throwable;

/**
 * Moves the ads of one batch (D29). It runs once: a batch that is not `queued` is left alone.
 */
class MoveAdBatch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $batchId) {}

    public function handle(AdMoveService $moves): void
    {
        $moves->runBatch($this->batchId);
    }

    public function failed(Throwable $exception): void
    {
        app(AdMoveService::class)->markBatchFailed($this->batchId);
    }
}
