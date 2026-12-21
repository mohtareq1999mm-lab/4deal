<?php

namespace Tests\Feature\Reports;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Reports\Models\ReportReason;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E9-04-03 to 09: `POST /api/v1/ads/{ad}/reports` (Epic 9 D17).
 */
class ReportAdTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(?User $user = null): User
    {
        $user ??= User::factory()->create(['status' => UserStatus::Active]);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($user));

        return $user;
    }

    private function dismissAs(Admin $admin, int $reportId): void
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($admin))->postJson("/api/v1/admin/reports/{$reportId}/dismiss")->assertOk()->assertJsonPath('data.status', 'handled');
    }

    public function test_t_c_e9_04_03_logged_in_user_reports_a_public_ad_with_a_reason_and_note(): void
    {
        $ad = Ad::factory()->live()->create();
        $reason = ReportReason::factory()->create();
        $user = $this->signIn();

        $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => $reason->id, 'note' => 'السعر غير حقيقي'])
            ->assertCreated()
            ->assertJsonPath('data.ad_id', $ad->id)
            ->assertJsonPath('data.reason_id', $reason->id)
            ->assertJsonPath('data.note', 'السعر غير حقيقي')
            ->assertJsonPath('data.status', 'open');
        $this->postJson('/api/v1/ads/'.Ad::factory()->live()->create()->id.'/reports', ['reason_id' => $reason->id])
            ->assertCreated()
            ->assertJsonPath('data.note', null);

        $this->assertDatabaseHas('reports', ['ad_id' => $ad->id, 'user_id' => $user->id, 'report_reason_id' => $reason->id, 'status' => 'open', 'outcome' => null, 'handled_at' => null]);

        // Not public: a pending ad is 404, the same rule as the ad page. No token: 401.
        $pending = Ad::factory()->create();
        $this->postJson("/api/v1/ads/{$pending->id}/reports", ['reason_id' => $reason->id])->assertNotFound()->assertJsonPath('code', 'http.not_found');

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->flushHeaders();
        $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => $reason->id])->assertStatus(401);
        $this->assertDatabaseCount('reports', 2);
    }

    public function test_t_c_e9_04_04_owner_cannot_report_their_own_ad(): void
    {
        $ad = Ad::factory()->live()->create();
        $this->signIn($ad->user()->firstOrFail());

        $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => ReportReason::factory()->create()->id])
            ->assertForbidden()
            ->assertJsonPath('code', 'reports.own_ad');

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_t_c_e9_04_05_inactive_reason_and_long_note_are_refused(): void
    {
        $ad = Ad::factory()->live()->create();
        $active = ReportReason::factory()->create();
        $this->signIn();

        $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => ReportReason::factory()->inactive()->create()->id])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation.failed')
            ->assertJsonValidationErrors('reason_id', 'errors');
        $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => $active->id, 'note' => str_repeat('ب', 1001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('note', 'errors');
        $this->postJson("/api/v1/ads/{$ad->id}/reports", [])->assertUnprocessable()->assertJsonValidationErrors('reason_id', 'errors');
        $this->assertDatabaseCount('reports', 0);

        $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => $active->id, 'note' => str_repeat('ب', 1000)])->assertCreated();
    }

    public function test_t_c_e9_04_06_duplicate_open_report_is_refused(): void
    {
        $ad = Ad::factory()->live()->create();
        $reason = ReportReason::factory()->create();
        $user = $this->signIn();

        $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => $reason->id])->assertCreated();
        $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => ReportReason::factory()->create()->id, 'note' => 'مرة أخرى'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'reports.already_open');

        // Two requests at once both pass the check: the unique key still lets only one open report in.
        $this->assertThrows(fn () => DB::table('reports')->insert([
            'ad_id' => $ad->id, 'user_id' => $user->id, 'report_reason_id' => $reason->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]), UniqueConstraintViolationException::class);

        $this->assertDatabaseCount('reports', 1);
    }

    public function test_t_c_e9_04_07_user_may_report_again_after_handling(): void
    {
        $ad = Ad::factory()->live()->create();
        $reason = ReportReason::factory()->create();
        $user = $this->signIn();
        $this->artisan('permissions:sync')->assertSuccessful();
        $role = Role::create(['name' => 'معالج البلاغات', 'guard_name' => 'admin'])->givePermissionTo('reports.handle');
        $admin = Admin::factory()->create()->assignRole($role);

        $first = (int) $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => $reason->id])->assertCreated()->json('data.id');
        $this->dismissAs($admin, $first);

        $this->signIn($user);
        $second = (int) $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => $reason->id])->assertCreated()->json('data.id');
        $this->dismissAs($admin, $second);

        $this->signIn($user);
        $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => $reason->id])->assertCreated()->assertJsonPath('data.status', 'open');
        $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => $reason->id])->assertStatus(409);

        $this->assertDatabaseCount('reports', 3);
    }

    public function test_t_c_e9_04_08_many_reports_do_not_suspend_the_ad(): void
    {
        $ad = Ad::factory()->live()->create();
        $before = Ad::query()->findOrFail($ad->id)->getAttributes();
        $reason = ReportReason::factory()->create();

        foreach (range(1, 15) as $ignored) {
            $this->signIn();
            $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => $reason->id])->assertCreated();
        }

        $this->assertDatabaseCount('reports', 15);
        $this->assertSame($before, Ad::query()->findOrFail($ad->id)->getAttributes());
        $this->getJson("/api/v1/ads/{$ad->id}")->assertOk();
    }

    public function test_t_c_e9_04_09_tenth_report_in_an_hour_passes_and_the_eleventh_is_429(): void
    {
        $reason = ReportReason::factory()->create();
        $ads = Ad::factory()->live()->count(12)->create();
        $user = $this->signIn();

        foreach ($ads->take(10) as $ad) {
            $this->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => $reason->id])->assertCreated();
        }

        $this->postJson("/api/v1/ads/{$ads[10]->id}/reports", ['reason_id' => $reason->id])
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'http.too_many_requests');
        $this->assertSame(10, DB::table('reports')->where('user_id', $user->id)->count());

        // The limit is per user: another user still reports.
        $this->signIn();
        $this->postJson("/api/v1/ads/{$ads[10]->id}/reports", ['reason_id' => $reason->id])->assertCreated();

        // An hour later the first user reports again.
        $this->travel(61)->minutes();
        $this->signIn($user);
        $this->postJson("/api/v1/ads/{$ads[11]->id}/reports", ['reason_id' => $reason->id])->assertCreated();
    }
}
