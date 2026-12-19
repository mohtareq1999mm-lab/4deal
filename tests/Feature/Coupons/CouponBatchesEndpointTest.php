<?php

namespace Tests\Feature\Coupons;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Coupons\Enums\CouponUseState;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponBatch;
use Modules\Coupons\Models\CouponUse;
use Modules\Coupons\Models\Partner;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Payments\Services\PaymentApprovalService;
use Modules\Settings\Settings;
use Modules\Subscriptions\Models\Package;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * E6-02 Coupon batches: create, change name and end date, disable, download the codes as CSV. Also the batch part of
 * E6-01 (TC-E6-01-04, TC-E6-01-05).
 */
class CouponBatchesEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
        $this->travelTo(Carbon::parse('2026-12-20 10:00:00'));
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

    private function manager(): static
    {
        return $this->actingAsAdminWith(['coupons.view', 'coupons.manage']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function body(Partner $partner, Package $package, array $overrides = []): array
    {
        return $overrides + [
            'partner_id' => $partner->id,
            'name' => 'Summer deal',
            'quantity' => 5,
            'prefix' => 'KFC',
            'digits' => 8,
            'discount_type' => 'percent',
            'discount_value' => 20,
            'starts_at' => '2026-12-21',
            'ends_at' => '2026-12-31',
            'uses_per_coupon' => 3,
            'package_ids' => [$package->id],
        ];
    }

    public function test_t_c_e6_02_01_batch_fields_are_validated(): void
    {
        $partner = Partner::factory()->create();
        $package = Package::factory()->create();
        $admin = $this->manager();
        $bad = [
            'partner_id' => [null, 99999],
            'name' => [null, str_repeat('a', 101)],
            'quantity' => [0, 10001, 'x'],
            'prefix' => ['kfc', 'KF', 'KFCC', 'K1C'],
            'digits' => [5, 13],
            'discount_type' => ['other'],
            'discount_value' => [0, -1],
            'starts_at' => ['21-12-2026'],
            'ends_at' => ['2026-12-19', '2026-12-20x'],
            'uses_per_coupon' => [0],
            'package_ids' => [[], 'x'],
        ];

        foreach ($bad as $field => $values) {
            foreach ($values as $value) {
                $admin->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package, [$field => $value]))
                    ->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors($field);
            }
        }

        $admin->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package, ['package_ids' => [99999]]))
            ->assertStatus(422)->assertJsonValidationErrors('package_ids.0');
        $admin->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package, ['discount_value' => 101]))
            ->assertStatus(422)->assertJsonValidationErrors('discount_value');
        $admin->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package, ['starts_at' => '2026-12-31', 'ends_at' => '2026-12-30']))
            ->assertStatus(422)->assertJsonValidationErrors('ends_at');

        $defaults = $this->body($partner, $package);
        unset($defaults['digits'], $defaults['uses_per_coupon']);
        $admin->postJson('/api/v1/admin/coupon-batches', $defaults + ['discount_value' => 150, 'discount_type' => 'fixed'])
            ->assertCreated()->assertJsonPath('data.digits', 6)->assertJsonPath('data.uses_per_coupon', 1);

        $this->assertSame(1, CouponBatch::count());
    }

    public function test_t_c_e6_02_02_batch_for_a_hidden_partner_gets_422(): void
    {
        $partner = Partner::factory()->hidden()->create();
        $package = Package::factory()->create();

        $this->manager()->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package))
            ->assertStatus(422)->assertJsonValidationErrors('partner_id');

        $this->assertSame(0, CouponBatch::count());
    }

    public function test_t_c_e6_02_03_creating_a_batch_of_1000_makes_1000_unique_codes_and_is_audited(): void
    {
        $partner = Partner::factory()->create();
        $package = Package::factory()->create();

        $id = $this->manager()->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package, ['quantity' => 1000]))
            ->assertCreated()
            ->assertJsonPath('data.quantity', 1000)
            ->assertJsonPath('data.coupon_counts', ['unused' => 1000, 'reserved' => 0, 'used' => 0, 'expired' => 0, 'disabled' => 0])
            ->json('data.id');

        $codes = Coupon::where('coupon_batch_id', $id)->pluck('code');
        $this->assertCount(1000, $codes);
        $this->assertCount(1000, $codes->unique());
        $this->assertSame(0, $codes->reject(fn (string $code): bool => preg_match('/^KFC\d{8}$/', $code) === 1)->count());

        $entry = AuditEntry::where('event', 'coupon_batch.created')->where('subject_id', $id)->sole();
        $this->assertSame('Summer deal', $entry->properties['new']['الاسم']);
    }

    public function test_t_c_e6_02_07_only_name_and_end_date_can_change(): void
    {
        $partner = Partner::factory()->create();
        $package = Package::factory()->create();
        $admin = $this->manager();
        $id = $admin->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package))->assertCreated()->json('data.id');

        foreach (['quantity' => 9, 'prefix' => 'ABC', 'digits' => 7, 'discount_type' => 'fixed', 'discount_value' => 5, 'starts_at' => '2026-12-22', 'uses_per_coupon' => 9, 'package_ids' => [$package->id], 'partner_id' => $partner->id] as $field => $value) {
            $admin->putJson("/api/v1/admin/coupon-batches/$id", ['name' => 'New', $field => $value])
                ->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors($field);
        }
        $admin->putJson("/api/v1/admin/coupon-batches/$id", ['ends_at' => '2026-12-20'])->assertStatus(422)->assertJsonValidationErrors('ends_at');
        $admin->putJson("/api/v1/admin/coupon-batches/$id", ['ends_at' => '2026-12-21'])->assertOk();
        $admin->putJson("/api/v1/admin/coupon-batches/$id", ['name' => 'x'])->assertOk()->assertJsonPath('data.name', 'x');

        $admin->putJson("/api/v1/admin/coupon-batches/$id", ['name' => 'Winter deal', 'ends_at' => '2027-01-15'])
            ->assertOk()->assertJsonPath('data.name', 'Winter deal')->assertJsonPath('data.ends_at', '2027-01-15')
            ->assertJsonPath('data.quantity', 5)->assertJsonPath('data.discount_value', 20);

        $this->assertSame(3, AuditEntry::where('event', 'coupon_batch.updated')->where('subject_id', $id)->count());
        $this->assertSame(5, CouponBatch::find($id)->quantity);
    }

    public function test_t_c_e6_02_08_disabled_batch_or_coupon_is_marked_disabled_and_audited(): void
    {
        $partner = Partner::factory()->create();
        $package = Package::factory()->create();
        $admin = $this->manager();
        $id = $admin->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package))->assertCreated()->json('data.id');
        $coupon = Coupon::where('coupon_batch_id', $id)->first();

        $admin->postJson("/api/v1/admin/coupons/$coupon->id/disable")->assertOk()->assertJsonPath('data.status', 'disabled');
        $admin->postJson("/api/v1/admin/coupons/$coupon->id/disable")->assertOk();
        $admin->getJson("/api/v1/admin/coupon-batches/$id")->assertJsonPath('data.coupon_counts.disabled', 1)->assertJsonPath('data.coupon_counts.unused', 4);

        $admin->postJson("/api/v1/admin/coupon-batches/$id/disable")->assertOk()->assertJsonPath('data.is_disabled', true)
            ->assertJsonPath('data.coupon_counts.disabled', 5);
        $admin->postJson("/api/v1/admin/coupon-batches/$id/disable")->assertOk();

        $this->assertSame(1, AuditEntry::where('event', 'coupon.disabled')->where('subject_id', $coupon->id)->count());
        $this->assertSame(1, AuditEntry::where('event', 'coupon_batch.disabled')->where('subject_id', $id)->count());
        $this->assertSame(5, Coupon::where('coupon_batch_id', $id)->count());
        $admin->deleteJson("/api/v1/admin/coupon-batches/$id")->assertStatus(405);
    }

    public function test_t_c_e6_02_08_disabled_batch_or_coupon_takes_no_new_use_and_keeps_reserved_ones(): void
    {
        Storage::fake('private');
        Queue::fake();
        $methodId = '11111111-1111-4111-8111-111111111111';
        app(Settings::class)->set('payment_methods', [
            ['id' => $methodId, 'type' => 'manual', 'name' => ['ar' => 'فودافون كاش', 'en' => 'Vodafone Cash'], 'instructions' => ['ar' => 'حوّل', 'en' => 'Transfer'], 'account_number' => '01000000000', 'enabled' => true],
        ]);
        $package = Package::factory()->create();
        $batch = CouponBatch::factory()->create(['package_ids' => [$package->id]]);
        $byCoupon = Coupon::factory()->for($batch, 'batch')->create();
        $byBatch = Coupon::factory()->for($batch, 'batch')->create();
        $user = fn (): User => User::factory()->create(['status' => UserStatus::Active]);
        $asUser = function (User $user): static {
            $this->app['auth']->forgetGuards();
            app('tymon.jwt')->unsetToken();

            return $this->withToken(JWTAuth::fromUser($user));
        };
        $requestIds = [];
        foreach ([$byCoupon, $byBatch] as $coupon) {
            $requestIds[] = $asUser($user())->post('/api/v1/me/payment-requests', [
                'package_id' => $package->id, 'method_id' => $methodId, 'coupon_code' => $coupon->code,
                'proof' => UploadedFile::fake()->image('proof.png', 100, 100),
            ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        }

        $admin = $this->manager();
        $admin->postJson("/api/v1/admin/coupons/$byCoupon->id/disable")->assertOk();
        $admin->postJson("/api/v1/admin/coupon-batches/$batch->id/disable")->assertOk();

        foreach ([$byCoupon, $byBatch] as $coupon) {
            $asUser($user())->postJson('/api/v1/me/coupons/check', ['package_id' => $package->id, 'coupon_code' => $coupon->code])
                ->assertStatus(422)->assertJsonPath('code', 'coupons.invalid');
        }
        $this->assertSame(2, CouponUse::where('state', CouponUseState::Reserved)->count());

        foreach ($requestIds as $requestId) {
            app(PaymentApprovalService::class)->approve(Admin::factory()->create(), $requestId);
        }
        $this->assertSame(2, CouponUse::where('state', CouponUseState::Confirmed)->count());
    }

    public function test_t_c_e6_02_09_codes_csv_lists_every_coupon_and_is_audited(): void
    {
        $partner = Partner::factory()->create();
        $package = Package::factory()->create();
        $admin = $this->manager();
        $id = $admin->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package))->assertCreated()->json('data.id');
        $disabled = Coupon::where('coupon_batch_id', $id)->orderBy('id')->first();
        $admin->postJson("/api/v1/admin/coupons/$disabled->id/disable")->assertOk();

        $response = $admin->get("/api/v1/admin/coupon-batches/$id/codes.csv")->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $lines = array_map('str_getcsv', explode("\n", trim($response->streamedContent())));

        $this->assertSame(['code', 'status'], $lines[0]);
        $this->assertCount(6, $lines);
        $this->assertSame([$disabled->code, 'disabled'], $lines[1]);
        $this->assertSame('unused', $lines[2][1]);
        $this->assertEqualsCanonicalizing(Coupon::where('coupon_batch_id', $id)->pluck('code')->all(), array_column(array_slice($lines, 1), 0));

        $entry = AuditEntry::where('event', 'coupon_batch.exported')->where('subject_id', $id)->sole();
        $this->assertNotNull($entry->actor_id);
    }

    public function test_t_c_e6_02_10_codes_csv_needs_coupons_manage(): void
    {
        $partner = Partner::factory()->create();
        $package = Package::factory()->create();
        $id = $this->manager()->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package))->assertCreated()->json('data.id');
        $coupon = Coupon::first();

        $viewer = $this->actingAsAdminWith(['coupons.view']);
        $viewer->get("/api/v1/admin/coupon-batches/$id/codes.csv")->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
        $viewer->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package))->assertForbidden();
        $viewer->putJson("/api/v1/admin/coupon-batches/$id", ['name' => 'x'])->assertForbidden();
        $viewer->postJson("/api/v1/admin/coupon-batches/$id/disable")->assertForbidden();
        $viewer->postJson("/api/v1/admin/coupons/$coupon->id/disable")->assertForbidden();
        $viewer->getJson("/api/v1/admin/coupon-batches/$id")->assertOk();
        $viewer->getJson('/api/v1/admin/coupon-batches')->assertOk()->assertJsonPath('meta.total', 1);

        $other = $this->actingAsAdminWith(['payments.view']);
        $other->getJson("/api/v1/admin/coupon-batches/$id")->assertForbidden();
        $other->get("/api/v1/admin/coupon-batches/$id/codes.csv")->assertForbidden();

        $this->assertSame(0, AuditEntry::where('event', 'coupon_batch.exported')->count());
        $this->assertFalse(CouponBatch::find($id)->is_disabled);
    }

    public function test_t_c_e6_01_04_hidden_partner_gets_no_new_batch_and_its_coupons_still_work(): void
    {
        $partner = Partner::factory()->create();
        $package = Package::factory()->create();
        $admin = $this->manager();
        $id = $admin->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package))->assertCreated()->json('data.id');

        $admin->postJson("/api/v1/admin/partners/$partner->id/hide")->assertOk();
        $admin->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package))->assertStatus(422)->assertJsonValidationErrors('partner_id');

        // "Still work": the batch stays unused and undisabled; using one is in CouponPurchaseTest (TC-E6-01-04).
        $admin->getJson("/api/v1/admin/coupon-batches/$id")->assertOk()->assertJsonPath('data.is_disabled', false)->assertJsonPath('data.coupon_counts.unused', 5);

        $admin->postJson("/api/v1/admin/partners/$partner->id/show")->assertOk();
        $admin->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package))->assertCreated();
    }

    public function test_t_c_e6_01_05_partner_counts_match_its_batches_and_coupons(): void
    {
        $partner = Partner::factory()->create();
        $empty = Partner::factory()->create();
        $package = Package::factory()->create();
        $admin = $this->manager();
        $first = $admin->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package, ['quantity' => 4]))->assertCreated()->json('data.id');
        $second = $admin->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package, ['quantity' => 3]))->assertCreated()->json('data.id');
        $admin->postJson("/api/v1/admin/coupon-batches/$second/disable")->assertOk();
        $admin->postJson('/api/v1/admin/coupons/'.Coupon::where('coupon_batch_id', $first)->value('id').'/disable')->assertOk();
        CouponBatch::whereKey($first)->update(['ends_at' => '2026-12-19 21:59:59']);
        $admin->postJson('/api/v1/admin/coupon-batches', $this->body($partner, $package, ['quantity' => 2]))->assertCreated()->json('data.id');

        $admin->getJson("/api/v1/admin/partners/$partner->id")->assertOk()
            ->assertJsonPath('data.batches_count', 3)
            ->assertJsonPath('data.coupon_counts', ['unused' => 2, 'reserved' => 0, 'used' => 0, 'expired' => 3, 'disabled' => 4]);
        $admin->getJson("/api/v1/admin/coupon-batches/$first")->assertJsonPath('data.coupon_counts.expired', 3)->assertJsonPath('data.coupon_counts.disabled', 1);
        $admin->getJson("/api/v1/admin/coupon-batches?partner_id=$partner->id")->assertJsonPath('meta.total', 3);

        $list = collect($admin->getJson('/api/v1/admin/partners')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame(3, $list[$partner->id]['batches_count']);
        $this->assertSame(2, $list[$partner->id]['coupon_counts']['unused']);
        $this->assertSame(0, $list[$empty->id]['batches_count']);
    }
}
