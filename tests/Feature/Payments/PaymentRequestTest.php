<?php

namespace Tests\Feature\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Enums\AdminStatus;
use Modules\Admin\Models\Admin;
use Modules\Audit\Enums\ActorType;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Notification\Services\NotificationTextRenderer;
use Modules\Payments\Enums\PaymentRequestStatus;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Notifications\PaymentRequestSubmittedNotification;
use Modules\Settings\Settings;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E5-02-01 to 09, 11, 12, TC-E5-01-08 and the cancel cases TC-E5-05-05 to 08: the user's payment requests.
 */
class PaymentRequestTest extends TestCase
{
    use RefreshDatabase;

    private const METHOD_ID = '11111111-1111-4111-8111-111111111111';

    private const OFF_METHOD_ID = '22222222-2222-4222-8222-222222222222';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        app(Settings::class)->set('payment_methods', [
            ['id' => self::METHOD_ID, 'type' => 'manual', 'name' => ['ar' => 'فودافون كاش', 'en' => 'Vodafone Cash'], 'instructions' => ['ar' => 'حوّل', 'en' => 'Transfer'], 'account_number' => '01000000000', 'enabled' => true],
            ['id' => self::OFF_METHOD_ID, 'type' => 'manual', 'name' => ['ar' => 'معطل'], 'instructions' => ['ar' => 'x'], 'account_number' => '0100', 'enabled' => false],
        ]);
    }

    private function actingAsUser(User $user): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($user));
    }

    private function user(): User
    {
        return User::factory()->create(['status' => UserStatus::Active]);
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->image('proof.png', 100, 100);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function submit(User $user, ?Package $package = null, array $overrides = []): TestResponse
    {
        $package ??= Package::factory()->create();

        return $this->actingAsUser($user)->post('/api/v1/me/payment-requests', $overrides + [
            'package_id' => $package->id,
            'method_id' => self::METHOD_ID,
            'proof' => $this->png(),
        ], ['Accept' => 'application/json']);
    }

    private function pendingFor(User $user, ?Package $package = null): PaymentRequest
    {
        return PaymentRequest::factory()->create(['user_id' => $user->id, 'package_id' => ($package ?? Package::factory()->create())->id]);
    }

    public function test_t_c_e5_02_01_user_submits_a_request_with_one_proof_file(): void
    {
        $user = $this->user();
        $package = Package::factory()->create(['price' => 300]);

        $response = $this->submit($user, $package)->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.package_id', $package->id)
            ->assertJsonPath('data.total', 300)
            ->assertJsonPath('data.discount', 0);

        $request = PaymentRequest::findOrFail($response->json('data.id'));
        $this->assertSame($user->id, $request->user_id);
        $this->assertSame(PaymentRequestStatus::Pending, $request->status);
        $response->assertJsonMissingPath('data.proof_path');
    }

    public function test_t_c_e5_02_02_missing_proof_gets_422(): void
    {
        $package = Package::factory()->create();

        $this->actingAsUser($this->user())->post('/api/v1/me/payment-requests', ['package_id' => $package->id, 'method_id' => self::METHOD_ID], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonStructure(['errors' => ['proof']]);

        $this->assertSame(0, PaymentRequest::count());
    }

    public function test_t_c_e5_02_03_wrong_type_size_or_magic_bytes_gets_422(): void
    {
        $user = $this->user();
        $fakePng = UploadedFile::fake()->createWithContent('proof.png', 'this is plain text, not an image');
        $gif = UploadedFile::fake()->createWithContent('proof.gif', base64_decode('R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw=='));
        $tooBig = UploadedFile::fake()->create('proof.pdf', 5121, 'application/pdf');

        foreach ([$fakePng, $gif, $tooBig] as $file) {
            $this->submit($user, null, ['proof' => $file])->assertStatus(422)->assertJsonStructure(['errors' => ['proof']]);
        }

        $this->assertSame(0, PaymentRequest::count());
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_t_c_e5_02_03_a_pdf_with_pdf_magic_bytes_is_accepted(): void
    {
        $pdf = UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

        $this->submit($this->user(), null, ['proof' => $pdf])->assertCreated();
    }

    public function test_t_c_e5_02_05_request_freezes_package_snapshot_and_method_copy(): void
    {
        $package = Package::factory()->create(['price' => 450, 'ads_count' => 7, 'home_page_slots' => 2, 'max_images_per_ad' => 5]);
        $id = $this->submit($this->user(), $package)->assertCreated()->json('data.id');

        $package->update(['price' => 999, 'ads_count' => 1]);
        app(Settings::class)->set('payment_methods', []);

        $request = PaymentRequest::findOrFail($id);
        $this->assertSame(450, $request->price);
        $this->assertSame(450, $request->total);
        $this->assertEquals(array_merge(['name' => ['ar' => $package->getTranslation('name', 'ar'), 'en' => $package->getTranslation('name', 'en')]], ['price' => 450, 'ads_count' => 7, 'home_page_slots' => 2, 'max_images_per_ad' => 5]), array_intersect_key($request->package_snapshot, array_flip(['name', 'price', 'ads_count', 'home_page_slots', 'max_images_per_ad'])));
        $this->assertEqualsCanonicalizing(Subscription::COPIED_FIELDS, array_keys($request->package_snapshot));
        $this->assertEquals(['id' => self::METHOD_ID, 'type' => 'manual', 'name' => ['ar' => 'فودافون كاش', 'en' => 'Vodafone Cash'], 'instructions' => ['ar' => 'حوّل', 'en' => 'Transfer'], 'account_number' => '01000000000', 'enabled' => true], $request->method);
    }

    public function test_t_c_e5_02_06_package_not_on_sale_gets_409(): void
    {
        $this->submit($this->user(), Package::factory()->stopped()->create())
            ->assertStatus(409)->assertJsonPath('code', 'packages.not_on_sale');

        $this->assertSame(0, PaymentRequest::count());
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_t_c_e5_02_07_second_pending_request_for_same_package_gets_409(): void
    {
        $user = $this->user();
        $package = Package::factory()->create();
        $this->submit($user, $package)->assertCreated();

        $this->submit($user, $package)->assertStatus(409)->assertJsonPath('code', 'payments.request_pending');

        $this->assertSame(1, PaymentRequest::count());
        $this->assertCount(1, Storage::disk('private')->allFiles());
    }

    public function test_t_c_e5_02_08_pending_requests_for_different_packages_are_allowed(): void
    {
        $user = $this->user();
        $package = Package::factory()->create();
        $this->submit($user, $package)->assertCreated();

        $this->submit($user)->assertCreated();
        $this->submit($this->user(), $package)->assertCreated();

        Subscription::factory()->create(['user_id' => $user->id, 'package_id' => $package->id]);
        $this->assertSame(3, PaymentRequest::count());
    }

    public function test_t_c_e5_02_09_eleventh_request_in_an_hour_is_throttled(): void
    {
        $user = $this->user();

        foreach (range(1, 10) as $ignored) {
            $this->submit($user)->assertCreated();
        }

        $this->submit($user)->assertStatus(429)->assertJsonPath('code', 'http.too_many_requests');
        $this->submit($this->user())->assertCreated();
    }

    public function test_t_c_e5_02_11_owner_lists_and_reads_own_requests_and_proof(): void
    {
        $user = $this->user();
        $first = $this->submit($user)->json('data.id');
        $second = $this->submit($user)->json('data.id');
        $this->submit($this->user())->assertCreated();

        $list = $this->actingAsUser($user)->getJson('/api/v1/me/payment-requests')->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertSame([$second, $first], array_column($list->json('data'), 'id'));

        $this->actingAsUser($user)->getJson("/api/v1/me/payment-requests/$first")->assertOk()->assertJsonPath('data.id', $first)->assertJsonPath('data.method.account_number', '01000000000');

        $proof = $this->actingAsUser($user)->get("/api/v1/me/payment-requests/$first/proof")->assertOk();
        $this->assertSame('image/png', $proof->headers->get('Content-Type'));
        $this->assertSame('nosniff', $proof->headers->get('X-Content-Type-Options'));
    }

    public function test_t_c_e5_02_12_another_users_request_or_proof_gets_404(): void
    {
        $this->getJson('/api/v1/me/payment-requests')->assertUnauthorized();
        $id = $this->submit($this->user())->json('data.id');
        $other = $this->user();

        $this->actingAsUser($other)->getJson("/api/v1/me/payment-requests/$id")->assertNotFound()->assertJsonPath('code', 'http.not_found');
        $this->actingAsUser($other)->getJson("/api/v1/me/payment-requests/$id/proof")->assertNotFound();
        $this->actingAsUser($other)->getJson('/api/v1/me/payment-requests/999999')->assertNotFound();
    }

    public function test_t_c_e5_01_08_request_with_disabled_method_gets_422(): void
    {
        $user = $this->user();

        foreach ([self::OFF_METHOD_ID, '33333333-3333-4333-8333-333333333333'] as $methodId) {
            $this->submit($user, null, ['method_id' => $methodId])->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonStructure(['errors' => ['method_id']]);
        }

        $this->assertSame(0, PaymentRequest::count());
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_t_c_e5_05_05_owner_cancels_a_pending_request_and_it_is_audited(): void
    {
        $user = $this->user();
        $request = $this->pendingFor($user);

        $this->actingAsUser($user)->postJson("/api/v1/me/payment-requests/$request->id/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(PaymentRequestStatus::Cancelled, $request->refresh()->status);
        $entry = AuditEntry::where('event', 'payment.cancelled')->sole();
        $this->assertSame($request->id, $entry->subject_id);
        $this->assertSame([ActorType::User->value, $user->id], [$entry->actor_type, $entry->actor_id]);
    }

    public function test_t_c_e5_05_06_new_request_for_the_same_package_after_cancel_works(): void
    {
        $user = $this->user();
        $package = Package::factory()->create();
        $id = $this->submit($user, $package)->json('data.id');
        $this->actingAsUser($user)->postJson("/api/v1/me/payment-requests/$id/cancel")->assertOk();

        $this->submit($user, $package)->assertCreated();
    }

    public function test_t_c_e5_05_07_cancelling_a_final_request_gets_409(): void
    {
        $user = $this->user();

        foreach ([PaymentRequestStatus::Approved, PaymentRequestStatus::Rejected, PaymentRequestStatus::Cancelled] as $status) {
            $request = PaymentRequest::factory()->create(['user_id' => $user->id, 'status' => $status]);

            $this->actingAsUser($user)->postJson("/api/v1/me/payment-requests/$request->id/cancel")
                ->assertStatus(409)->assertJsonPath('code', 'payments.request_not_pending');
            $this->assertSame($status, $request->refresh()->status);
        }

        $this->assertSame(0, AuditEntry::where('event', 'payment.cancelled')->count());
    }

    public function test_t_c_e5_05_08_cancelling_another_users_request_gets_404(): void
    {
        $request = $this->pendingFor($this->user());

        $this->actingAsUser($this->user())->postJson("/api/v1/me/payment-requests/$request->id/cancel")->assertNotFound();
        $this->assertSame(PaymentRequestStatus::Pending, $request->refresh()->status);
    }

    public function test_t_c_e5_05_04_new_request_for_the_same_package_after_rejection_works(): void
    {
        $user = $this->user();
        $package = Package::factory()->create();
        $id = $this->submit($user, $package)->json('data.id');
        $this->submit($user, $package)->assertStatus(409);

        PaymentRequest::findOrFail($id)->update(['status' => PaymentRequestStatus::Rejected, 'rejection_reason' => 'blurry']);

        $this->submit($user, $package)->assertCreated();
        $this->actingAsUser($user)->getJson("/api/v1/me/payment-requests/$id")->assertOk()
            ->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.rejection_reason', 'blurry');
    }

    public function test_t_c_e5_02_13_admins_with_payments_view_get_an_in_app_notification_only(): void
    {
        $this->artisan('permissions:sync')->assertSuccessful();
        $viewRole = Role::create(['name' => 'viewer', 'guard_name' => 'admin']);
        $viewRole->syncPermissions(['payments.view']);
        $otherRole = Role::create(['name' => 'other', 'guard_name' => 'admin']);
        $otherRole->syncPermissions(['payments.reject']);
        $viaRole = Admin::factory()->create()->assignRole($viewRole);
        $direct = Admin::factory()->create()->givePermissionTo('payments.view');
        $superAdmin = Admin::factory()->create()->assignRole(Role::findByName('super-admin', 'admin'));
        $without = Admin::factory()->create()->assignRole($otherRole);
        $suspended = Admin::factory()->create(['status' => AdminStatus::Deactivated])->assignRole($viewRole);

        Notification::fake();
        $user = $this->user();
        $package = Package::factory()->create(['price' => 300]);
        $this->submit($user, $package)->assertCreated();

        Notification::assertSentTo([$viaRole, $direct, $superAdmin], PaymentRequestSubmittedNotification::class, function (PaymentRequestSubmittedNotification $notification) use ($viaRole, $user): bool {
            $data = $notification->toArray($viaRole);
            $this->assertSame(['database'], $notification->via($viaRole));
            $this->assertSame('payment_request_submitted', $data['event']);
            $this->assertSame(300, $data['params']['total']);
            $this->assertSame($user->name, $data['params']['user']);

            return true;
        });
        Notification::assertNotSentTo([$without, $suspended], PaymentRequestSubmittedNotification::class);
        Notification::assertNothingSentTo($user);
    }

    public function test_t_c_e5_02_13_the_notification_is_stored_for_the_admin_and_sends_no_mail(): void
    {
        $this->artisan('permissions:sync')->assertSuccessful();
        $admin = Admin::factory()->create()->givePermissionTo('payments.view');
        Mail::fake();

        $this->submit($this->user(), Package::factory()->create(['price' => 300]))->assertCreated();

        $row = $admin->notifications()->sole();
        $this->assertSame('payment_request_submitted', $row->data['event']);
        $this->assertStringContainsString('300', (string) app(NotificationTextRenderer::class)->render($row->data, 'en'));
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_t_c_e5_02_13_a_submit_without_synced_permissions_still_works(): void
    {
        $this->submit($this->user())->assertCreated();
    }
}
