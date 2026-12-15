<?php

namespace Tests\Integration\Ads;

use App\Support\Api\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Ads\Models\Ad;
use Modules\Ads\Services\AllowanceService;
use Modules\Identity\Models\User;
use Modules\Settings\Settings;
use Tests\TestCase;

/**
 * TC-E3-03-03 and the held-slot rule (D7 to D9) in one place.
 */
class AllowanceServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e3_03_03_parallel_submits_cannot_pass_the_slot_limit(): void
    {
        // One PHPUnit process cannot race two requests inside RefreshDatabase's transaction, so this proves the
        // mechanism that makes a race safe: the user row is locked (FOR UPDATE) before the held slots are counted.
        $user = User::factory()->create();
        Ad::factory()->count(1)->create(['user_id' => $user->id]);
        DB::enableQueryLog();
        DB::flushQueryLog();

        DB::transaction(fn () => app(AllowanceService::class)->takeSlot($user));

        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn (string $sql): string => strtolower($sql))->values();
        $lock = $queries->search(fn (string $sql): bool => str_contains($sql, 'from `users`') && str_contains($sql, 'for update'));
        $count = $queries->search(fn (string $sql): bool => str_contains($sql, 'from `ads`'));

        $this->assertIsInt($lock, 'The user row must be locked.');
        $this->assertIsInt($count);
        $this->assertLessThan($count, $lock, 'The lock comes before the held slots are counted.');
    }

    public function test_the_limit_is_refused_with_no_free_slot(): void
    {
        $user = User::factory()->create();
        Ad::factory()->count(2)->create(['user_id' => $user->id]);

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('ads.no_free_slot');
        DB::transaction(fn () => app(AllowanceService::class)->takeSlot($user));
    }

    public function test_rejected_and_deleted_ads_do_not_hold_a_slot_but_every_other_status_does(): void
    {
        $user = User::factory()->create();
        Ad::factory()->rejected()->create(['user_id' => $user->id]);
        Ad::factory()->pending()->create(['user_id' => $user->id])->delete();

        foreach (['pending', 'live', 'paused', 'expired', 'suspended'] as $state) {
            Ad::factory()->{$state}()->create(['user_id' => $user->id]);
        }

        $this->assertSame(5, app(AllowanceService::class)->heldSlots($user));
    }

    public function test_a_final_suspension_releases_its_slot_after_a_month_only_while_renewal_is_on(): void
    {
        $user = User::factory()->create();
        $fresh = Ad::factory()->suspended()->create(['user_id' => $user->id, 'suspension_mode' => 'final', 'published_at' => now()->subDays(10)]);
        $old = Ad::factory()->suspended()->create(['user_id' => $user->id, 'suspension_mode' => 'final', 'published_at' => now()->subDays(40)]);
        $correction = Ad::factory()->suspended()->create(['user_id' => $user->id, 'suspension_mode' => 'correction', 'published_at' => now()->subDays(40)]);
        $service = app(AllowanceService::class);

        $this->assertSame(2, $service->heldSlots($user), 'The old final suspension is released; a correction suspension never is.');
        $this->assertFalse($service->holdsSlot($old));
        $this->assertTrue($service->holdsSlot($fresh));
        $this->assertTrue($service->holdsSlot($correction));

        app(Settings::class)->set('free_allowance_renews_monthly', false);

        $this->assertSame(3, $service->heldSlots($user));
    }

    public function test_renewable_at_is_one_month_after_publication_for_an_expired_ad_while_renewal_is_on(): void
    {
        $service = app(AllowanceService::class);
        $expired = Ad::factory()->expired()->make(['published_at' => now()->subDays(12)]);

        $this->assertEquals($expired->published_at->copy()->addMonthNoOverflow()->timestamp, $service->renewableAt($expired)->timestamp);
        $this->assertNull($service->renewableAt(Ad::factory()->live()->make()));

        app(Settings::class)->set('free_allowance_renews_monthly', false);

        $this->assertNull($service->renewableAt($expired));
    }
}
