<?php

namespace Tests\Feature\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Audit\Enums\ActorType;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Notification\Services\NotificationTextRenderer;
use Modules\Payments\Enums\PaymentRequestStatus;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Notifications\PaymentRejectedNotification;
use Modules\Subscriptions\Models\Package;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E5-03-01 to 07 and the reject side of TC-E5-05-01 to 04.
 */
class AdminPaymentRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        $this->artisan('permissions:sync')->assertSuccessful();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWith(array $permissions): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    private function viewer(): static
    {
        return $this->actingAsAdminWith(['payments.view']);
    }

    private function rejecter(): static
    {
        return $this->actingAsAdminWith(['payments.view', 'payments.reject']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function requestOf(array $overrides = []): PaymentRequest
    {
        return PaymentRequest::factory()->create($overrides);
    }

    public function test_t_c_e5_03_01_pending_list_is_oldest_first_with_pending_count(): void
    {
        $newer = $this->requestOf(['created_at' => '2026-12-10 10:00:00']);
        $older = $this->requestOf(['created_at' => '2026-12-01 10:00:00']);
        $this->requestOf(['status' => PaymentRequestStatus::Rejected]);

        $response = $this->viewer()->getJson('/api/v1/admin/payment-requests')->assertOk()
            ->assertJsonPath('meta.pending_count', 2)
            ->assertJsonPath('meta.total', 2);

        $this->assertSame([$older->id, $newer->id], array_column($response->json('data'), 'id'));
        $response->assertJsonPath('data.0.total', $older->total)
            ->assertJsonPath('data.0.method.name', 'Vodafone Cash')
            ->assertJsonPath('data.0.user.id', $older->user_id)
            ->assertJsonPath('data.0.package_name', $older->package_snapshot['name']['en'])
            ->assertJsonMissingPath('data.0.proof_path');
    }

    public function test_t_c_e5_03_02_list_filters_by_status_package_method_user_and_dates(): void
    {
        $package = Package::factory()->create();
        $user = User::factory()->create(['status' => UserStatus::Active]);
        $methodId = '99999999-9999-4999-8999-999999999999';
        // 21:30 UTC on 9 Dec is 23:30 in Cairo (still the 9th); 22:30 UTC on 9 Dec is 00:30 on the 10th.
        $lateNinth = $this->requestOf(['created_at' => '2026-12-09 21:30:00', 'package_id' => $package->id]);
        $earlyTenth = $this->requestOf(['created_at' => '2026-12-09 22:30:00', 'user_id' => $user->id, 'method_id' => $methodId]);
        $rejected = $this->requestOf(['status' => PaymentRequestStatus::Rejected, 'created_at' => '2026-12-05 10:00:00']);
        $cancelled = $this->requestOf(['status' => PaymentRequestStatus::Cancelled, 'created_at' => '2026-12-06 10:00:00']);

        $ids = fn (string $query): array => array_column($this->viewer()->getJson("/api/v1/admin/payment-requests?$query")->assertOk()->json('data'), 'id');

        $this->assertSame([$lateNinth->id, $earlyTenth->id], $ids(''));
        $this->assertSame([$cancelled->id], $ids('status=cancelled'));
        $this->assertSame([$rejected->id], $ids('status=rejected'));
        $this->assertSame([$lateNinth->id], $ids("package_id=$package->id"));
        $this->assertSame([$earlyTenth->id], $ids("method_id=$methodId"));
        $this->assertSame([$earlyTenth->id], $ids("user_id=$user->id"));
        $this->assertSame([$lateNinth->id], $ids('from=2026-12-09&to=2026-12-09'));
        $this->assertSame([$earlyTenth->id], $ids('from=2026-12-10&to=2026-12-10'));
        $this->assertSame([$lateNinth->id, $earlyTenth->id], $ids('from=2026-12-09'));
        $this->assertSame([$earlyTenth->id, $lateNinth->id], array_reverse($ids('')), 'oldest first only for pending');
    }

    public function test_t_c_e5_03_02_a_bad_filter_gets_422_and_newest_first_outside_pending(): void
    {
        $this->viewer()->getJson('/api/v1/admin/payment-requests?status=nope')->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->viewer()->getJson('/api/v1/admin/payment-requests?from=10-12-2026')->assertStatus(422);

        $old = $this->requestOf(['status' => PaymentRequestStatus::Rejected, 'created_at' => '2026-12-01 10:00:00']);
        $new = $this->requestOf(['status' => PaymentRequestStatus::Rejected, 'created_at' => '2026-12-02 10:00:00']);

        $this->assertSame([$new->id, $old->id], array_column($this->viewer()->getJson('/api/v1/admin/payment-requests?status=rejected')->json('data'), 'id'));
    }

    public function test_t_c_e5_03_03_detail_flags_a_package_changed_since_request(): void
    {
        $request = $this->requestOf();

        $this->viewer()->getJson("/api/v1/admin/payment-requests/$request->id")->assertOk()
            ->assertJsonPath('data.package_changed', false)
            ->assertJsonPath('data.package_snapshot.price', $request->price)
            ->assertJsonPath('data.method.account_number', '01000000000');

        Package::findOrFail($request->package_id)->update(['price' => $request->price + 100]);

        $this->viewer()->getJson("/api/v1/admin/payment-requests/$request->id")->assertOk()
            ->assertJsonPath('data.package_changed', true)
            ->assertJsonPath('data.package_snapshot.price', $request->price)
            ->assertJsonPath('data.total', $request->total);

        $this->viewer()->getJson('/api/v1/admin/payment-requests/999999')->assertNotFound()->assertJsonPath('code', 'http.not_found');
    }

    public function test_t_c_e5_03_04_admin_with_payments_view_streams_the_proof(): void
    {
        $request = $this->requestOf();
        Storage::disk('private')->put($request->proof_path, 'png-bytes');

        $response = $this->viewer()->get("/api/v1/admin/payment-requests/$request->id/proof")->assertOk();

        $this->assertSame('png-bytes', $response->streamedContent());
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame(0, AuditEntry::where('event', 'like', 'payment.%')->count(), 'viewing a proof is not audited');

        $this->viewer()->getJson("/api/v1/admin/payment-requests/$request->id/proof")->assertOk();
        $missing = $this->requestOf();
        $this->viewer()->getJson("/api/v1/admin/payment-requests/$missing->id/proof")->assertNotFound();
    }

    public function test_t_c_e5_03_05_admin_without_payments_view_gets_403_on_proof(): void
    {
        $request = $this->requestOf();
        Storage::disk('private')->put($request->proof_path, 'png-bytes');

        $this->actingAsAdminWith(['payments.reject', 'settings.view'])->getJson("/api/v1/admin/payment-requests/$request->id/proof")
            ->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
        $this->actingAsAdminWith(['settings.view'])->getJson('/api/v1/admin/payment-requests')->assertForbidden();
        $this->actingAsAdminWith(['settings.view'])->getJson("/api/v1/admin/payment-requests/$request->id")->assertForbidden();

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withHeaders(['Authorization' => ''])->getJson("/api/v1/admin/payment-requests/$request->id/proof")->assertUnauthorized();
    }

    public function test_t_c_e5_03_06_proof_has_no_public_url(): void
    {
        $request = $this->requestOf();
        Storage::disk('private')->put($request->proof_path, 'png-bytes');

        $body = $this->viewer()->getJson("/api/v1/admin/payment-requests/$request->id")->assertOk()->getContent();
        $list = $this->viewer()->getJson('/api/v1/admin/payment-requests')->assertOk()->getContent();

        foreach ([$body, $list] as $json) {
            $this->assertStringNotContainsString($request->proof_path, $json);
            $this->assertStringNotContainsString('storage/', $json);
            $this->assertStringNotContainsString('X-Amz', $json);
        }

        $this->assertNotNull(json_decode($body, true)['data']['proof_url']);
        $this->assertStringEndsWith("/api/v1/admin/payment-requests/$request->id/proof", json_decode($body, true)['data']['proof_url']);
        $this->assertFalse(Storage::disk('public')->exists($request->proof_path));
    }

    public function test_t_c_e5_03_07_approve_and_reject_need_their_own_permission(): void
    {
        $request = $this->requestOf();
        $reject = "/api/v1/admin/payment-requests/$request->id/reject";
        $approve = "/api/v1/admin/payment-requests/$request->id/approve";

        $this->viewer()->postJson($reject, ['reason' => 'blurry'])->assertForbidden();
        $this->actingAsAdminWith(['payments.approve'])->postJson($reject, ['reason' => 'blurry'])->assertForbidden();
        $this->viewer()->postJson($approve)->assertForbidden();
        $this->actingAsAdminWith(['payments.reject'])->postJson($approve)->assertForbidden();
        $this->assertSame(PaymentRequestStatus::Pending, $request->refresh()->status);

        $this->actingAsAdminWith(['payments.approve'])->postJson($approve)->assertOk();
        $this->actingAsAdminWith(['payments.reject'])->postJson($reject, ['reason' => 'blurry'])->assertStatus(409);

        $other = $this->requestOf();
        $this->actingAsAdminWith(['payments.reject'])->postJson("/api/v1/admin/payment-requests/$other->id/reject", ['reason' => 'blurry'])->assertOk();
    }

    public function test_t_c_e5_05_01_reject_needs_a_reason_up_to_500_characters(): void
    {
        $request = $this->requestOf();
        $url = "/api/v1/admin/payment-requests/$request->id/reject";

        foreach ([[], ['reason' => ''], ['reason' => '   '], ['reason' => str_repeat('x', 501)], ['reason' => ['a']]] as $body) {
            $this->rejecter()->postJson($url, $body)->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonStructure(['errors' => ['reason']]);
        }

        $this->assertSame(PaymentRequestStatus::Pending, $request->refresh()->status);

        $reason = str_repeat('س', 500);
        $this->rejecter()->postJson($url, ['reason' => $reason])->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', $reason);
        $this->assertSame($reason, $request->refresh()->rejection_reason);
    }

    public function test_t_c_e5_05_02_rejection_is_audited_and_notifies_in_app_and_email(): void
    {
        Notification::fake();
        $user = User::factory()->create(['status' => UserStatus::Active, 'locale' => 'en']);
        $request = $this->requestOf(['user_id' => $user->id]);

        $this->rejecter()->postJson("/api/v1/admin/payment-requests/$request->id/reject", ['reason' => 'Amount does not match'])->assertOk();

        $entry = AuditEntry::where('event', 'payment.rejected')->sole();
        $this->assertSame($request->id, $entry->subject_id);
        $this->assertSame(ActorType::Admin->value, $entry->actor_type);
        $this->assertSame('Amount does not match', $entry->reason);

        Notification::assertSentTo($user, PaymentRejectedNotification::class, function (PaymentRejectedNotification $notification) use ($user): bool {
            $data = $notification->toArray($user);
            $this->assertSame(['database', 'mail'], $notification->via($user));
            $this->assertSame('payment_rejected', $data['event']);
            $this->assertSame('Amount does not match', $data['params']['reason']);
            $this->assertStringContainsString('Amount does not match', $notification->toMail($user)->render());

            return true;
        });
    }

    public function test_t_c_e5_05_02_rejection_reaches_the_user_in_the_app_text_of_their_language(): void
    {
        $user = User::factory()->create(['status' => UserStatus::Active]);
        $request = $this->requestOf(['user_id' => $user->id]);

        $this->rejecter()->postJson("/api/v1/admin/payment-requests/$request->id/reject", ['reason' => 'الصورة غير واضحة'])->assertOk();

        $row = $user->notifications()->sole();
        $this->assertSame('payment_rejected', $row->data['event']);
        $this->assertStringContainsString('الصورة غير واضحة', (string) app(NotificationTextRenderer::class)->render($row->data, 'ar'));
    }

    public function test_t_c_e5_05_03_rejecting_a_non_pending_request_gets_409(): void
    {
        Notification::fake();

        foreach ([PaymentRequestStatus::Approved, PaymentRequestStatus::Rejected, PaymentRequestStatus::Cancelled] as $status) {
            $request = $this->requestOf(['status' => $status]);

            $this->rejecter()->postJson("/api/v1/admin/payment-requests/$request->id/reject", ['reason' => 'late'])
                ->assertStatus(409)->assertJsonPath('code', 'payments.request_not_pending');
            $this->assertSame($status, $request->refresh()->status);
        }

        $this->rejecter()->postJson('/api/v1/admin/payment-requests/999999/reject', ['reason' => 'x'])->assertNotFound();
        $this->assertSame(0, AuditEntry::where('event', 'payment.rejected')->count());
        Notification::assertNothingSent();
    }
}
