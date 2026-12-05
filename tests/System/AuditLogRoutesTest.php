<?php

namespace Tests\System;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuditLogRoutesTest extends TestCase
{
    public function test_t_c_e1_05_07_no_route_changes_an_audit_entry(): void
    {
        $found = [];

        /** @var LaravelRoute $route */
        foreach (Route::getRoutes() as $route) {
            if (! str_contains($route->uri(), 'audit')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                $found[] = "$method {$route->uri()}";
            }
        }

        $this->assertEqualsCanonicalizing(['GET api/v1/admin/audit-logs', 'HEAD api/v1/admin/audit-logs'], $found);
    }
}
