<?php

namespace Tests\Feature\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Audit\Enums\ActorType;
use Modules\Audit\Models\AuditEntry;
use Modules\Payments\Enums\PaymentRequestStatus;
use Modules\Payments\Models\Invoice;
use Modules\Payments\Models\PaymentRequest;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Package;
use Modules\Subscriptions\Models\Subscription;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E5-04-01, TC-E5-04-04 and TC-E5-06-02 through the Admin approve route.
 */
class ApprovePaymentRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        $this->artisan('permissions:sync')->assertSuccessful();
    }

    /**
     * @return array{0: static, 1: Admin}
     */
    private function approver(): array
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions(['payments.approve']);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return [$this->withToken(JWTAuth::fromUser($admin)), $admin];
    }

    public function test_t_c_e5_04_01_approval_creates_approved_purchase_invoice_and_audit(): void
    {
        $request = PaymentRequest::factory()->create();
        [$client, $admin] = $this->approver();

        $client->postJson("/api/v1/admin/payment-requests/$request->id/approve")->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $request->refresh();
        $this->assertSame(PaymentRequestStatus::Approved, $request->status);
        $this->assertSame($admin->id, $request->reviewed_by);
        $this->assertNotNull($request->reviewed_at);

        $subscription = Subscription::where('user_id', $request->user_id)->sole();
        $this->assertSame(SubscriptionSource::Purchase, $subscription->source);
        $this->assertSame(SubscriptionStatus::Approved, $subscription->status);
        $this->assertNull($subscription->starts_at);
        $this->assertNull($subscription->ends_at);

        $invoice = Invoice::where('payment_request_id', $request->id)->sole();
        $this->assertMatchesRegularExpression('/^INV-\d{4}-000001$/', $invoice->number);
        $this->assertSame($subscription->id, $invoice->subscription_id);
        $this->assertSame($request->total, $invoice->total);
        $this->assertSame(0, $invoice->discount);

        $entry = AuditEntry::where('event', 'payment.approved')->sole();
        $this->assertSame(ActorType::Admin->value, $entry->actor_type);
        $this->assertSame($admin->id, (int) $entry->actor_id);
        $this->assertSame($invoice->number, $entry->properties['new']['invoice_number']);
        $this->assertSame($subscription->id, $entry->properties['new']['subscription_id']);
    }

    public function test_t_c_e5_04_04_approving_a_non_pending_request_gets_409(): void
    {
        foreach ([PaymentRequestStatus::Approved, PaymentRequestStatus::Rejected, PaymentRequestStatus::Cancelled] as $status) {
            $request = PaymentRequest::factory()->create(['status' => $status]);

            $this->approver()[0]->postJson("/api/v1/admin/payment-requests/$request->id/approve")
                ->assertStatus(409)->assertJsonPath('code', 'payments.request_not_pending');
            $this->assertSame($status, $request->refresh()->status);
        }

        $this->assertSame(0, Subscription::count());
        $this->assertSame(0, Invoice::count());
        $this->approver()[0]->postJson('/api/v1/admin/payment-requests/999999/approve')->assertNotFound();
    }

    public function test_t_c_e5_06_02_price_change_after_issue_does_not_alter_the_invoice(): void
    {
        $request = PaymentRequest::factory()->create();
        $this->approver()[0]->postJson("/api/v1/admin/payment-requests/$request->id/approve")->assertOk();
        $before = Invoice::sole()->getAttributes();

        $request->user->update(['name' => 'Renamed User']);
        $package = $request->package_id;
        Package::findOrFail($package)->update(['price' => 99999, 'name' => ['ar' => 'اسم جديد', 'en' => 'New name']]);

        $this->assertEquals($before, Invoice::sole()->getAttributes());
        $this->assertSame($request->price, Invoice::sole()->total);
    }
}
