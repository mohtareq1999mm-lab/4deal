<?php

namespace Tests\System;

use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponBatch;
use Modules\Coupons\Models\CouponUse;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Payments\Models\PaymentRequest;
use Modules\Payments\Services\PaymentRequestService;
use Modules\Settings\Settings;
use Modules\Subscriptions\Models\Package;
use Tests\TestCase;

/**
 * Not wrapped in a test transaction: the rival request must really commit on its own connection.
 */
class CouponLastUseRaceTest extends TestCase
{
    use DatabaseMigrations;

    private const METHOD_ID = '11111111-1111-4111-8111-111111111111';

    public function test_t_c_e6_04_07_two_simultaneous_attempts_on_the_last_use_only_one_succeeds(): void
    {
        Storage::fake('private');
        app(Settings::class)->set('payment_methods', [
            ['id' => self::METHOD_ID, 'type' => 'manual', 'name' => ['ar' => 'فودافون كاش', 'en' => 'Vodafone Cash'], 'instructions' => ['ar' => 'حوّل', 'en' => 'Transfer'], 'account_number' => '01000000000', 'enabled' => true],
        ]);
        config(['database.connections.rival' => config('database.connections.'.config('database.default'))]);

        $package = Package::factory()->create();
        $coupon = Coupon::factory()->for(CouponBatch::factory()->state(['package_ids' => [$package->id], 'uses_per_coupon' => 1]), 'batch')->create();
        $loser = User::factory()->create(['status' => UserStatus::Active]);
        $winner = User::factory()->create(['status' => UserStatus::Active]);

        // The winner's transaction commits its reserved use after the loser took its snapshot and before the loser locks the coupon.
        $raced = false;
        DB::listen(function ($query) use (&$raced, $coupon, $winner): void {
            if ($raced || ! str_contains($query->sql, 'from `payment_requests`')) {
                return;
            }
            $raced = true;
            DB::connection('rival')->table('coupon_uses')->insert([
                'coupon_id' => $coupon->id, 'user_id' => $winner->id, 'payment_request_id' => 999, 'state' => 'reserved',
                'reserved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        try {
            app(PaymentRequestService::class)->submit($loser, $package->id, self::METHOD_ID, UploadedFile::fake()->image('proof.png', 100, 100), $coupon->code);
            $this->fail('The second attempt on the last use must be refused.');
        } catch (ApiException $exception) {
            $this->assertSame('coupons.used_up', $exception->errorCode->value);
        }

        $this->assertTrue($raced);
        $this->assertSame(0, PaymentRequest::count());
        $this->assertSame(1, CouponUse::count());
        $this->assertSame($winner->id, CouponUse::sole()->user_id);
    }
}
