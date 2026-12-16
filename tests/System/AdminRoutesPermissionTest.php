<?php

namespace Tests\System;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminRoutesPermissionTest extends TestCase
{
    /** Sign-in steps the signed-in Admin's own permission list and own notifications. */
    private const ALLOW_LIST = [
        'POST api/v1/admin/auth/login',
        'POST api/v1/admin/auth/verify',
        'POST api/v1/admin/auth/refresh',
        'POST api/v1/admin/auth/logout',
        'GET api/v1/admin/me/permissions',
        'GET api/v1/admin/notifications',
        'GET api/v1/admin/notifications/unread-count',
        'POST api/v1/admin/notifications/read-all',
        'POST api/v1/admin/notifications/{notification}/read',
        'POST api/v1/admin/auth/change-password',
        'POST api/v1/admin/auth/backup-codes/regenerate',
        'POST api/v1/admin/invitations/code',
        'POST api/v1/admin/invitations/accept',
    ];

    public function test_t_c_e1_04_06_every_admin_route_has_permission_middleware(): void
    {
        $missing = [];
        $seen = 0;

        /** @var LaravelRoute $route */
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/admin')) {
                continue;
            }

            $seen++;
            $hasPermission = collect($route->gatherMiddleware())
                ->contains(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'permission:'));

            foreach ($route->methods() as $method) {
                $key = "$method {$route->uri()}";

                if ($method !== 'HEAD' && ! $hasPermission && ! in_array($key, self::ALLOW_LIST, true)) {
                    $missing[] = $key;
                }
            }
        }

        $this->assertGreaterThan(5, $seen);
        $this->assertSame([], $missing, 'Admin routes without a permission middleware.');
    }
}
