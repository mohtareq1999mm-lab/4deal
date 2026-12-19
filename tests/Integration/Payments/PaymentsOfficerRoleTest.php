<?php

namespace Tests\Integration\Payments;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Authorization\Database\Seeders\AuthorizationSeeder;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * TC-E5-03-08: the Payments officer role holds the three payment permissions on a fresh seed and on a database whose
 * role was seeded before they existed.
 */
class PaymentsOfficerRoleTest extends TestCase
{
    use RefreshDatabase;

    private const ROLE = 'مسؤول مدفوعات';

    private const PAYMENT_PERMISSIONS = ['payments.view', 'payments.approve', 'payments.reject'];

    /** Epic 6 D14: the role also manages coupons. */
    private const COUPON_PERMISSIONS = ['coupons.view', 'coupons.manage'];

    public function test_t_c_e5_03_08_payments_officer_role_holds_the_three_permissions(): void
    {
        $this->seed(AuthorizationSeeder::class);

        $held = Role::findByName(self::ROLE, 'admin')->permissions->pluck('name')->all();

        $this->assertEqualsCanonicalizing(['settings.view', 'settings.update_payment_methods', ...self::PAYMENT_PERMISSIONS, ...self::COUPON_PERMISSIONS], $held);
    }

    public function test_t_c_e5_03_08_an_existing_role_gets_them_when_the_seeder_runs_again(): void
    {
        $this->artisan('permissions:sync')->assertSuccessful();
        $role = Role::create(['name' => self::ROLE, 'guard_name' => 'admin']);
        $role->syncPermissions(['settings.view', 'settings.update_payment_methods']);
        $this->assertFalse($role->hasPermissionTo('payments.view'));

        $this->seed(AuthorizationSeeder::class);

        $held = Role::findByName(self::ROLE, 'admin')->permissions->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['settings.view', 'settings.update_payment_methods', ...self::PAYMENT_PERMISSIONS, ...self::COUPON_PERMISSIONS], $held);
    }

    public function test_t_c_e5_03_08_super_admin_gets_them_through_sync(): void
    {
        $this->artisan('permissions:sync')->assertSuccessful();

        foreach (self::PAYMENT_PERMISSIONS as $permission) {
            $this->assertTrue(Role::findByName('super-admin', 'admin')->hasPermissionTo($permission), $permission);
        }
    }
}
