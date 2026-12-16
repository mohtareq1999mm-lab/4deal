<?php

namespace Tests\Integration\Payments;

use App\Support\Time\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Payments\Enums\PaymentRequestStatus;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Services\PaymentRequestService;
use Modules\Payments\Services\PaymentReviewService;
use Modules\Settings\Settings;
use Modules\Subscriptions\Models\Package;
use Tests\TestCase;

/**
 * TC-E5-02-04, TC-E5-02-10 and TC-E5-05-09 (cancel and reject sides).
 */
class PaymentRequestRecordsTest extends TestCase
{
    use RefreshDatabase;

    private const METHOD_ID = '11111111-1111-4111-8111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        Storage::fake('public');
        app(Settings::class)->set('payment_methods', [
            ['id' => self::METHOD_ID, 'type' => 'manual', 'name' => ['ar' => 'فودافون كاش'], 'instructions' => ['ar' => 'حوّل'], 'account_number' => '01000000000', 'enabled' => true],
        ]);
    }

    private function submit(User $user): PaymentRequest
    {
        return app(PaymentRequestService::class)->submit($user, Package::factory()->create()->id, self::METHOD_ID, UploadedFile::fake()->image('proof.png', 80, 80));
    }

    public function test_t_c_e5_02_04_proof_is_stored_on_the_private_disk(): void
    {
        $request = $this->submit(User::factory()->create(['status' => UserStatus::Active]));

        $this->assertStringStartsWith('payment-proofs/', $request->proof_path);
        $this->assertStringEndsWith('.png', $request->proof_path);
        Storage::disk('private')->assertExists($request->proof_path);
        Storage::disk('public')->assertMissing($request->proof_path);
        $this->assertSame([$request->proof_path], Storage::disk('private')->allFiles());
    }

    public function test_t_c_e5_02_10_pending_request_never_changes_by_itself(): void
    {
        $request = $this->submit(User::factory()->create(['status' => UserStatus::Active]));
        $before = $request->fresh()->getAttributes();

        $this->travel(90)->days();
        foreach (['subscriptions:tick', 'ads:expire', 'ads:purge', 'ads:clean-media'] as $command) {
            $this->artisan($command)->assertSuccessful();
        }

        $this->assertSame($before, $request->fresh()->getAttributes());
        $this->assertSame(PaymentRequestStatus::Pending, $request->fresh()->status);
    }

    public function test_t_c_e5_05_09_cancelled_requests_keep_row_and_proof(): void
    {
        $user = User::factory()->create(['status' => UserStatus::Active]);
        $request = $this->submit($user);

        app(PaymentRequestService::class)->cancel($user, $request->id);

        $this->travel(90)->days();
        $this->artisan('ads:purge')->assertSuccessful();
        $this->artisan('ads:clean-media')->assertSuccessful();

        $this->assertSame(PaymentRequestStatus::Cancelled, $request->fresh()->status);
        Storage::disk('private')->assertExists($request->proof_path);
    }

    public function test_rejection_sets_reviewed_at_from_business_time_stored_in_utc(): void
    {
        $request = $this->submit(User::factory()->create(['status' => UserStatus::Active]));
        $this->mock(BusinessTime::class)->shouldReceive('now')->andReturn(CarbonImmutable::parse('2027-01-10 12:00:00', 'Africa/Cairo'));

        app(PaymentReviewService::class)->reject(Admin::factory()->create(), $request->id, 'blurry');

        $this->assertSame('2027-01-10 10:00:00', DB::table('payment_requests')->where('id', $request->id)->value('reviewed_at'));
    }

    public function test_t_c_e5_05_09_rejected_requests_keep_row_and_proof(): void
    {
        $request = $this->submit(User::factory()->create(['status' => UserStatus::Active]));

        app(PaymentReviewService::class)->reject(Admin::factory()->create(), $request->id, 'blurry');

        $this->travel(90)->days();
        $this->artisan('ads:purge')->assertSuccessful();
        $this->artisan('ads:clean-media')->assertSuccessful();

        $this->assertSame(PaymentRequestStatus::Rejected, $request->fresh()->status);
        $this->assertSame('blurry', $request->fresh()->rejection_reason);
        Storage::disk('private')->assertExists($request->proof_path);
    }
}
