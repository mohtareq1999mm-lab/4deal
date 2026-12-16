<?php

namespace Modules\Payments\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Payments\Services\InvoiceDocumentService;

/**
 * After an approval commits: makes the invoice PDF once and sends "payment confirmed" once (D10). A failure never
 * touches the approval; the job retries 5 times (1, 5, 15 and 60 minutes apart) and then reaches the failed-job alert.
 */
class ProcessInvoiceDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> Seconds. */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public int $invoiceId)
    {
        $this->onQueue('default');
    }

    public function handle(InvoiceDocumentService $documents): void
    {
        $documents->deliver($this->invoiceId);
    }
}
