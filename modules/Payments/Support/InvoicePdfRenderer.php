<?php

namespace Modules\Payments\Support;

use App\Support\Files\PrivateFileStore;
use App\Support\Time\BusinessTime;
use Illuminate\Support\Facades\File;
use Modules\Payments\Models\Invoice;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Draws the invoice PDF with mPDF (D21, D23). It shows only what the invoice row froze at issue time, in the invoice's
 * own locale: Arabic is shaped and laid out right to left, and the signature sits bottom right in Arabic and bottom left
 * in English. No tax lines: it is an internal document, not a tax invoice.
 *
 * mPDF is GPL-2.0-only. That is fine only while the backend runs on our own servers (see docs/epic-5/IMPLEMENTATION.md).
 */
class InvoicePdfRenderer
{
    public function __construct(private PrivateFileStore $files, private BusinessTime $time) {}

    public function html(Invoice $invoice): string
    {
        return view('payments::invoice-pdf', [
            'invoice' => $invoice,
            'locale' => $invoice->locale,
            'date' => $this->time->local($invoice->issued_at)->format('Y-m-d'),
        ])->render();
    }

    /**
     * @return string The PDF bytes.
     */
    public function render(Invoice $invoice): string
    {
        $tempDir = storage_path('framework/cache/mpdf');
        File::ensureDirectoryExists($tempDir);

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'tempDir' => $tempDir,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);
        $rtl = $invoice->locale === 'ar';
        $mpdf->SetDirectionality($rtl ? 'rtl' : 'ltr');
        $mpdf->WriteHTML($this->html($invoice));

        $signature = $invoice->signature_path === null ? null : $this->files->contents($invoice->signature_path);

        if ($signature !== null) {
            // A4 is 210 x 297 mm: 55 mm wide, 20 mm from the side edge, bottom right in Arabic and bottom left in English.
            $mpdf->imageVars['signature'] = $signature;
            $mpdf->Image('var:signature', $rtl ? 135 : 20, 240, 55);
        }

        return $mpdf->Output('', Destination::STRING_RETURN);
    }
}
