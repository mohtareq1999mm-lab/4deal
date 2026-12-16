<?php

namespace Tests\Integration\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Identity\Models\User;
use Modules\Payments\Jobs\ProcessInvoiceDocument;
use Modules\Payments\Models\Invoice;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Notifications\PaymentConfirmedNotification;
use Modules\Payments\Services\InvoiceDocumentService;
use Modules\Payments\Services\PaymentApprovalService;
use Modules\Payments\Support\InvoicePdfRenderer;
use Modules\Subscriptions\Models\Subscription;
use RuntimeException;
use Tests\TestCase;

/**
 * TC-E5-04-06, 04-07 and TC-E5-06-06: the job that makes the invoice PDF once and sends "payment confirmed" once.
 */
class InvoiceDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
    }

    /**
     * Approves a fresh request with the queue faked, so the job is run by hand.
     */
    private function approvedInvoice(string $locale = 'ar'): Invoice
    {
        Queue::fake();
        $request = PaymentRequest::factory()->for(User::factory()->state(['locale' => $locale]))->create();
        app(PaymentApprovalService::class)->approve(Admin::factory()->create(), $request->id);

        return Invoice::orderByDesc('id')->firstOrFail();
    }

    private function runJob(Invoice $invoice): void
    {
        (new ProcessInvoiceDocument($invoice->id))->handle(app(InvoiceDocumentService::class));
    }

    public function test_approval_queues_the_job_after_commit_with_five_tries_and_the_d10_backoff(): void
    {
        $invoice = $this->approvedInvoice();

        Queue::assertPushed(ProcessInvoiceDocument::class, fn (ProcessInvoiceDocument $job): bool => $job->invoiceId === $invoice->id
            && $job->tries === 5
            && $job->backoff === [60, 300, 900, 3600]);
    }

    public function test_t_c_e5_04_06_pdf_job_retries_without_a_second_notification(): void
    {
        $invoice = $this->approvedInvoice();
        Notification::fake();
        $attempts = 0;
        $this->mock(InvoicePdfRenderer::class)->shouldReceive('render')->twice()->andReturnUsing(function () use (&$attempts): string {
            if (++$attempts === 1) {
                throw new RuntimeException('mpdf down');
            }

            return '%PDF-test';
        });

        try {
            $this->runJob($invoice);
            $this->fail('The first attempt should have failed.');
        } catch (RuntimeException) {
        }
        Notification::assertNothingSent();
        $this->assertNull($invoice->refresh()->pdf_path);

        $this->runJob($invoice);
        $this->runJob($invoice);
        $this->runJob($invoice);

        Notification::assertSentToTimes($invoice->user, PaymentConfirmedNotification::class, 1);
        $this->assertNotNull($invoice->refresh()->pdf_path);
        $this->assertCount(1, Storage::disk('private')->allFiles('invoices'));
    }

    public function test_t_c_e5_04_07_pdf_failure_keeps_the_approval(): void
    {
        $invoice = $this->approvedInvoice();
        $this->mock(InvoicePdfRenderer::class)->shouldReceive('render')->andThrow(new RuntimeException('mpdf down'));

        try {
            $this->runJob($invoice);
            $this->fail('The job should have failed.');
        } catch (RuntimeException) {
        }

        $this->assertSame('approved', PaymentRequest::sole()->status->value);
        $this->assertSame(1, Subscription::count());
        $this->assertNull($invoice->refresh()->pdf_path);
    }

    public function test_t_c_e5_06_06_pdf_is_rendered_once_in_the_user_locale_with_discount_line(): void
    {
        foreach (['ar' => ['فاتورة', 'dir="rtl"', 'الخصم'], 'en' => ['Invoice', 'dir="ltr"', 'Discount']] as $locale => $expected) {
            $invoice = $this->approvedInvoice($locale);
            Notification::fake();
            $this->runJob($invoice);
            $path = $invoice->refresh()->pdf_path;
            $this->runJob($invoice);

            $this->assertSame($path, $invoice->refresh()->pdf_path);
            $this->assertStringStartsWith('%PDF', Storage::disk('private')->get($path));

            // The user changes name and language after approval: the PDF is not made again from live data.
            $invoice->user->update(['name' => 'Changed Name', 'locale' => $locale === 'ar' ? 'en' : 'ar']);
            $html = app(InvoicePdfRenderer::class)->html($invoice->refresh());
            foreach ($expected as $needle) {
                $this->assertStringContainsString($needle, $html, $locale);
            }
            $this->assertStringContainsString(e($invoice->user_name), $html);
            $this->assertStringNotContainsString('Changed Name', $html);
            $this->assertStringContainsString(number_format($invoice->total), $html);
            $this->assertStringNotContainsString('<img', $html, 'The signature is drawn by the renderer, not the HTML.');

        }
    }
}
