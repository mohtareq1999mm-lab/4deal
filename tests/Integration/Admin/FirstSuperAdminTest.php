<?php

namespace Tests\Integration\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Tests\TestCase;

class FirstSuperAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e1_12_01_first_super_admin_created_from_env_once(): void
    {
        config(['admin.first_super_admin' => ['name' => 'Owner', 'email' => 'Owner@Example.com', 'password' => 'a-long-password-1']]);

        $this->artisan('admin:create-first')->assertSuccessful();
        $this->artisan('admin:create-first')->assertSuccessful();

        $admin = Admin::sole();
        $this->assertSame('Owner', $admin->name);
        $this->assertTrue($admin->must_change_password);
        $this->assertTrue($admin->isActive());
        $this->assertTrue($admin->hasRole('super-admin'));
        $this->assertNotSame('a-long-password-1', $admin->password);
    }

    public function test_command_fails_without_env_values(): void
    {
        config(['admin.first_super_admin' => ['name' => 'Owner', 'email' => null, 'password' => null]]);

        $this->artisan('admin:create-first')->assertFailed();
        $this->assertSame(0, Admin::count());
    }
}
