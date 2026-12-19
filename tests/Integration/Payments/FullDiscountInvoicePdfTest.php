<?php

namespace Tests\Integration\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Identity\Models\User;
use Modules\Payments\Models\Invoice;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Services\PaymentApprovalService;
use Modules\Payments\Support\InvoicePdfRenderer;
use Tests\TestCase;

/**
 * TC-E6-06-06: the invoice of a request without a method has no method row, in Arabic and English (D13).
 */
class FullDiscountInvoicePdfTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e6_06_06_pdf_in_arabic_and_english_has_no_method_row(): void
    {
        Storage::fake('private');
        Queue::fake();

        foreach (['ar' => 'طريقة الدفع', 'en' => 'Payment method'] as $locale => $methodLabel) {
            $request = PaymentRequest::factory()->for(User::factory()->state(['locale' => $locale]))
                ->create(['method_id' => null, 'method' => null, 'proof_path' => null]);
            $request->update(['discount' => $request->price, 'total' => 0]);
            app(PaymentApprovalService::class)->approve(Admin::factory()->create(), $request->id);

            $html = app(InvoicePdfRenderer::class)->html(Invoice::where('payment_request_id', $request->id)->sole());

            $this->assertStringContainsString(__('invoice.discount', [], $locale), $html, $locale);
            $this->assertStringNotContainsString($methodLabel, $html, $locale);
        }
    }
}
