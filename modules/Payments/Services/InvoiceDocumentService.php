<?php

namespace Modules\Payments\Services;

use App\Support\Files\PrivateFileStore;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Repositories\UserRepository;
use Modules\Notification\Services\ReminderService;
use Modules\Payments\Notifications\PaymentConfirmedNotification;
use Modules\Payments\Repositories\InvoiceRepository;
use Modules\Payments\Support\InvoicePdfRenderer;

/**
 * The work after an approval commits (D10): render the invoice PDF once onto the private disk, then tell the user once.
 * Both steps are safe to repeat, so a retried job neither renders nor sends a second time.
 */
class InvoiceDocumentService
{
    public const MILESTONE = 'payment_confirmed';

    public function __construct(
        private InvoiceRepository $invoices,
        private InvoicePdfRenderer $renderer,
        private PrivateFileStore $files,
        private UserRepository $users,
        private ReminderService $reminders,
    ) {}

    public function deliver(int $invoiceId): void
    {
        // The row lock makes two parallel jobs render one file.
        $invoice = DB::transaction(function () use ($invoiceId) {
            $invoice = $this->invoices->findForUpdate($invoiceId);

            if ($invoice !== null && $invoice->pdf_path === null) {
                $this->invoices->update($invoice, ['pdf_path' => $this->files->putContents($this->renderer->render($invoice), 'invoices', 'pdf')]);
            }

            return $invoice;
        });

        if ($invoice === null) {
            return;
        }

        $this->reminders->sendOnce(
            $invoice,
            self::MILESTONE,
            new PaymentConfirmedNotification($invoice->package_name, $invoice->total, $invoice->number, $invoice->pdf_path),
            $this->users->find($invoice->user_id),
        );
    }
}
