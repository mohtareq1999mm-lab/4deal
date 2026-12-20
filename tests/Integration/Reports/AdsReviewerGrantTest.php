<?php

namespace Tests\Integration\Reports;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Modules\Authorization\Database\Seeders\AuthorizationSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Epic 9 D20: the review and report permissions, and what the ads reviewer role gets.
 */
class AdsReviewerGrantTest extends TestCase
{
    use RefreshDatabase;

    private const ROLE = 'مراجع إعلانات';

    public function test_t_c_e9_05_09_permissions_sync_grants_the_ads_reviewer_only_on_creation_and_skips_a_missing_role(): void
    {
        Log::spy();

        $this->artisan('permissions:sync')
            ->expectsOutputToContain(self::ROLE)
            ->assertSuccessful();

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, self::ROLE))->once();
        $superAdmin = Role::findByName('super-admin', 'admin');
        foreach (['reviews.moderate', 'reports.handle', 'report_reasons.manage'] as $permission) {
            $this->assertTrue($superAdmin->hasPermissionTo($permission), $permission);
        }
        $this->assertSame('إدارة أسباب البلاغات', trans('authorization::permissions.report_reasons.manage', [], 'ar'));

        Permission::whereIn('name', ['reviews.moderate', 'reports.handle', 'report_reasons.manage'])->delete();
        $role = Role::create(['name' => self::ROLE, 'guard_name' => 'admin']);

        $this->artisan('permissions:sync')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['reviews.moderate', 'reports.handle'], $role->fresh()->permissions->pluck('name')->all());

        $role->revokePermissionTo('reports.handle');
        $this->artisan('permissions:sync')->assertSuccessful();

        $this->assertFalse($role->fresh()->hasPermissionTo('reports.handle'));
    }

    public function test_t_c_e9_05_10_authorization_seeder_gives_the_ads_reviewer_four_permissions(): void
    {
        $this->seed(AuthorizationSeeder::class);

        $role = Role::findByName(self::ROLE, 'admin');

        foreach (['reviews.moderate', 'reports.handle', 'ads.review', 'ads.suspend'] as $permission) {
            $this->assertTrue($role->hasPermissionTo($permission), $permission);
        }
        $this->assertFalse($role->hasPermissionTo('report_reasons.manage'));
        $this->assertFalse($role->hasPermissionTo('ads.move'));
    }
}
