<?php

namespace Tests\System;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModuleSkeletonTest extends TestCase
{
    public function test_six_module_providers_are_registered(): void
    {
        foreach (['Identity', 'Admin', 'Authorization', 'Audit', 'Settings', 'Notification'] as $module) {
            $this->assertArrayHasKey(
                "Modules\\{$module}\\{$module}ServiceProvider",
                $this->app->getLoadedProviders(),
            );
        }
    }

    public function test_route_list_works(): void
    {
        $this->assertSame(0, Artisan::call('route:list', ['--path' => 'api']));
    }

    public function test_jwt_guards_use_15_minute_ttl_and_lock_subject(): void
    {
        $this->assertSame('jwt', config('auth.guards.api.driver'));
        $this->assertSame('jwt', config('auth.guards.admin.driver'));
        $this->assertSame(15, config('jwt.ttl'));
        $this->assertTrue(config('jwt.lock_subject'));
    }
}
