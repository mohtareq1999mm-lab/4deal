<?php

namespace Tests\Integration\Payments;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Time\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Models\User;
use Modules\Payments\Enums\PaymentRequestStatus;
use Modules\Payments\Models\Invoice;
use Modules\Payments\Models\InvoiceCounter;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Services\PaymentApprovalService;
use Modules\Payments\Services\PaymentRequestService;
use Modules\Settings\Services\SettingsService;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;
use RuntimeException;
use Tests\TestCase;

/**
 * TC-E5-04-02, 03, 05 and TC-E5-06-01, 03, 04, 05: approval in one transaction and the invoice row.
 */
class PaymentApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        $this->admin = Admin::factory()->create();
    }

    private function approve(PaymentRequest $request): PaymentRequest
    {
        return app(PaymentApprovalService::class)->approve($this->admin, $request->id);
    }

    public function test_t_c_e5_04_02_failure_in_the_middle_leaves_no_subscription_and_no_invoice(): void
    {
        $request = PaymentRequest::factory()->create();
        // The audit entry is the last write, so everything before it must roll back.
        $this->mock(AuditLogger::class)->shouldReceive('log')->once()->andThrow(new RuntimeException('audit down'));

        try {
            $this->approve($request);
            $this->fail('The approval should have failed.');
        } catch (RuntimeException $e) {
            $this->assertSame('audit down', $e->getMessage());
        }

        $this->assertSame(PaymentRequestStatus::Pending, $request->refresh()->status);
        $this->assertNull($request->reviewed_by);
        $this->assertSame(0, Subscription::count());
        $this->assertSame(0, Invoice::count());
    }

    public function test_t_c_e5_04_03_subscription_gets_the_frozen_terms_not_the_edited_package(): void
    {
        $request = PaymentRequest::factory()->create();
        $frozen = $request->package_snapshot;
        Package::findOrFail($request->package_id)->update(['price' => $frozen['price'] + 500, 'ads_count' => $frozen['ads_count'] + 10, 'period_days' => $frozen['period_days'] + 30]);

        $this->approve($request);

        $subscription = Subscription::sole();
        $this->assertSame($frozen['price'], $subscription->price);
        $this->assertSame($frozen['ads_count'], $subscription->ads_count);
        $this->assertSame($frozen['period_days'], $subscription->period_days);
        $this->assertEquals($frozen['name'], $subscription->name);
        $this->assertSame($request->package_id, $subscription->package_id);
    }

    public function test_t_c_e5_04_05_approve_and_cancel_at_once_only_one_wins(): void
    {
        $user = User::factory()->create();
        $cancelFirst = PaymentRequest::factory()->create(['user_id' => $user->id]);
        $approveFirst = PaymentRequest::factory()->create(['user_id' => $user->id]);
        $cancel = fn (PaymentRequest $request) => app(PaymentRequestService::class)->cancel($user, $request->id);
        $statusOf = fn (PaymentRequest $request) => $request->refresh()->status;

        $cancel($cancelFirst);
        $this->assertSame(ErrorCode::PaymentsRequestNotPending, $this->errorOf(fn () => $this->approve($cancelFirst)));
        $this->assertSame(PaymentRequestStatus::Cancelled, $statusOf($cancelFirst));

        $this->approve($approveFirst);
        $this->assertSame(ErrorCode::PaymentsRequestNotPending, $this->errorOf(fn () => $cancel($approveFirst)));
        $this->assertSame(PaymentRequestStatus::Approved, $statusOf($approveFirst));

        $this->assertSame(1, Subscription::count());
        $this->assertSame(1, Invoice::count());
    }

    public function test_t_c_e5_06_01_invoice_exists_only_after_approval(): void
    {
        Queue::fake(); // The PDF job is #78: until it runs the invoice has no file.
        $request = PaymentRequest::factory()->create();
        $this->assertSame(0, Invoice::count());

        $this->approve($request);

        $invoice = Invoice::sole();
        $this->assertSame($request->id, $invoice->payment_request_id);
        $this->assertSame($request->user->name, $invoice->user_name);
        $this->assertSame($request->user->mobile, $invoice->user_mobile);
        $this->assertSame($request->package_snapshot['name']['ar'], $invoice->package_name['ar']);
        $this->assertSame($request->price, $invoice->price);
        $this->assertSame(0, $invoice->discount);
        $this->assertSame($request->total, $invoice->total);
        $this->assertSame('Vodafone Cash', $invoice->method_name['en']);
        $this->assertNull($invoice->pdf_path);
    }

    public function test_t_c_e5_06_03_new_signature_upload_does_not_change_an_issued_invoice(): void
    {
        $first = app(SettingsService::class)->uploadInvoiceSignature($this->admin, UploadedFile::fake()->image('sign.png', 50, 20));
        $this->approve(PaymentRequest::factory()->create());
        $this->assertSame($first, Invoice::sole()->signature_path);

        $second = app(SettingsService::class)->uploadInvoiceSignature($this->admin, UploadedFile::fake()->image('sign2.png', 50, 20));
        $this->assertNotSame($first, $second);
        $this->assertSame($first, Invoice::sole()->signature_path);

        $this->approve(PaymentRequest::factory()->create());
        $this->assertSame($second, Invoice::orderByDesc('id')->first()->signature_path);
    }

    public function test_t_c_e5_06_04_numbers_are_sequential_per_cairo_year_without_gaps(): void
    {
        // 22:30 UTC on 31 December is already 1 January in Cairo.
        $this->travelTo('2026-12-31 20:30:00');
        $this->approve(PaymentRequest::factory()->create());
        $this->approve(PaymentRequest::factory()->create());
        $this->travelTo('2026-12-31 22:30:00');
        $this->approve(PaymentRequest::factory()->create());
        $this->approve(PaymentRequest::factory()->create());

        $this->assertSame(['INV-2026-000001', 'INV-2026-000002', 'INV-2027-000001', 'INV-2027-000002'], Invoice::orderBy('id')->pluck('number')->all());
    }

    public function test_t_c_e5_06_05_rolled_back_approval_does_not_use_a_number(): void
    {
        $failing = PaymentRequest::factory()->create();
        $calls = 0;
        $this->mock(AuditLogger::class)->shouldReceive('log')->twice()->andReturnUsing(function () use (&$calls): AuditEntry {
            if (++$calls === 1) {
                throw new RuntimeException('audit down');
            }

            return new AuditEntry;
        });

        try {
            $this->approve($failing);
        } catch (RuntimeException) {
        }

        $this->assertSame(0, InvoiceCounter::count());
        $this->approve($failing);

        $this->assertSame(['INV-'.now()->setTimezone('Africa/Cairo')->year.'-000001'], Invoice::pluck('number')->all());
    }

    public function test_approval_sets_reviewed_at_from_business_time_stored_in_utc(): void
    {
        Queue::fake(); // The mocked clock only answers now(); the PDF job is not under test.
        $this->mock(BusinessTime::class)->shouldReceive('now')->andReturn(CarbonImmutable::parse('2027-01-10 12:00:00', 'Africa/Cairo'));
        $request = PaymentRequest::factory()->create();

        $this->approve($request);

        $this->assertSame('2027-01-10 10:00:00', DB::table('payment_requests')->where('id', $request->id)->value('reviewed_at'));
    }

    public function test_approval_fails_cleanly_when_the_package_row_is_gone(): void
    {
        $request = PaymentRequest::factory()->create();
        Schema::disableForeignKeyConstraints();
        Package::whereKey($request->package_id)->delete();
        Schema::enableForeignKeyConstraints();

        $this->assertSame(ErrorCode::NotFound, $this->errorOf(fn () => $this->approve($request)));

        $this->assertSame(PaymentRequestStatus::Pending, $request->refresh()->status);
        $this->assertSame(0, Subscription::count());
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, InvoiceCounter::count());
    }

    private function errorOf(callable $action): ?ErrorCode
    {
        try {
            $action();
        } catch (ApiException $e) {
            return $e->errorCode;
        }

        return null;
    }
}
