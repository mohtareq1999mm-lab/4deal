<?php

namespace Modules\Payments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Payments\Models\Invoice;

/**
 * One invoice as its owner sees it: the frozen copy, with names in the reader's language. The file path is never
 * shown; the PDF is streamed (D13, D24).
 *
 * @property Invoice $resource
 */
class InvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $invoice = $this->resource;
        $locale = app()->getLocale();

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'issued_at' => $invoice->issued_at->toIso8601String(),
            'package_name' => ($invoice->package_name[$locale] ?? null) ?: ($invoice->package_name['ar'] ?? ''),
            'ads_count' => $invoice->ads_count,
            'period_days' => $invoice->period_days,
            'method' => $invoice->method_name === null ? null : (($invoice->method_name[$locale] ?? null) ?: ($invoice->method_name['ar'] ?? '')),
            'price' => $invoice->price,
            'discount' => $invoice->discount,
            'total' => $invoice->total,
            'coupon_code' => $invoice->coupon_code,
            'pdf_ready' => $invoice->pdf_path !== null,
        ];
    }
}
