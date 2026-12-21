<?php

namespace Tests\Feature\Reports;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Ads\Models\Ad;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E9-04-01, 02, 10: report reasons managed by the Admin and the public list (Epic 9 D16, D20).
 */
class ReportReasonsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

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

    private function manager(): static
    {
        return $this->actingAsAdminWith(['report_reasons.manage']);
    }

    /**
     * @return array<string, mixed>
     */
    private function reason(string $ar, string $en, int $sortOrder, bool $isActive = true): array
    {
        return ['name' => ['ar' => $ar, 'en' => $en], 'position' => $sortOrder, 'is_active' => $isActive];
    }

    private function createReason(string $ar, string $en, int $sortOrder): int
    {
        return (int) $this->manager()->postJson('/api/v1/admin/report-reasons', $this->reason($ar, $en, $sortOrder))->assertCreated()->json('data.id');
    }

    public function test_t_c_e9_04_01_admin_manages_reasons_and_users_see_only_active_ones(): void
    {
        $this->manager()->postJson('/api/v1/admin/report-reasons', $this->reason('احتيال', 'Fraud', 2))
            ->assertCreated()
            ->assertJsonPath('data.name.ar', 'احتيال')
            ->assertJsonPath('data.name.en', 'Fraud')
            ->assertJsonPath('data.position', 2)
            ->assertJsonPath('data.is_active', true);
        $spam = $this->createReason('إعلان مكرر', 'Duplicate ad', 1);
        $offensive = $this->createReason('محتوى مسيء', 'Offensive content', 3);

        $this->manager()->putJson("/api/v1/admin/report-reasons/{$offensive}", $this->reason('محتوى مسيء', 'Offensive content', 3, false))
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
        $this->manager()->putJson("/api/v1/admin/report-reasons/{$spam}", $this->reason('إعلان مكرر أو سبام', 'Duplicate or spam', 1))
            ->assertOk()
            ->assertJsonPath('data.name.en', 'Duplicate or spam');

        $this->manager()->getJson('/api/v1/admin/report-reasons')->assertOk()->assertJsonCount(3, 'data');

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->withHeader('Accept-Language', 'en')->getJson('/api/v1/report-reasons')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $spam)
            ->assertJsonPath('data.0.name', 'Duplicate or spam')
            ->assertJsonPath('data.1.name', 'Fraud');
        $this->withHeader('Accept-Language', 'ar')->getJson('/api/v1/report-reasons')->assertJsonPath('data.1.name', 'احتيال');

        $this->assertSame(1, AuditEntry::query()->where('event', 'report_reason.created')->where('subject_id', $spam)->count());
        $deactivation = AuditEntry::query()->where('event', 'report_reason.updated')->where('subject_id', $offensive)->sole();
        $this->assertEquals(['مفعّل' => true], $deactivation->properties['old']);
        $this->assertEquals(['مفعّل' => false], $deactivation->properties['new']);
    }

    public function test_t_c_e9_04_02_a_reason_in_use_can_be_deactivated_not_deleted(): void
    {
        $reason = $this->createReason('احتيال', 'Fraud', 1);
        $ad = Ad::factory()->live()->create();
        $user = User::factory()->create(['status' => UserStatus::Active]);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($user))->postJson("/api/v1/ads/{$ad->id}/reports", ['reason_id' => $reason])->assertCreated();

        // There is no delete endpoint, and the database refuses to delete a reason a report uses.
        $this->manager()->deleteJson("/api/v1/admin/report-reasons/{$reason}")->assertStatus(405);
        $this->assertThrows(fn () => DB::table('report_reasons')->where('id', $reason)->delete(), QueryException::class);

        $this->manager()->putJson("/api/v1/admin/report-reasons/{$reason}", $this->reason('احتيال', 'Fraud', 1, false))
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('report_reasons', ['id' => $reason, 'is_active' => false]);
        $this->assertDatabaseHas('reports', ['ad_id' => $ad->id, 'report_reason_id' => $reason]);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->flushHeaders();
        $this->getJson('/api/v1/report-reasons')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_t_c_e9_04_10_reason_management_needs_report_reasons_manage(): void
    {
        $reason = $this->createReason('احتيال', 'Fraud', 1);
        $calls = [
            ['GET', '/api/v1/admin/report-reasons'],
            ['POST', '/api/v1/admin/report-reasons'],
            ['PUT', "/api/v1/admin/report-reasons/{$reason}"],
        ];

        foreach ($calls as [$method, $uri]) {
            $this->actingAsAdminWith(['reports.handle', 'reviews.moderate'])->json($method, $uri, $this->reason('سبام', 'Spam', 2))
                ->assertStatus(403)
                ->assertJsonPath('code', 'auth.forbidden');

            $this->app['auth']->forgetGuards();
            app('tymon.jwt')->unsetToken();
            $this->flushHeaders();
            $this->json($method, $uri, $this->reason('سبام', 'Spam', 2))->assertStatus(401);
        }

        $this->assertDatabaseCount('report_reasons', 1);
        $this->assertDatabaseHas('report_reasons', ['id' => $reason, 'position' => 1]);
    }
}
