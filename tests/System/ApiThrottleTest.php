<?php

namespace Tests\System;

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiThrottleTest extends TestCase
{
    /** Routes that must also carry their own stricter limiter, as 'METHOD uri' => limiter name. */
    private const STRICT = [
        'POST api/v1/auth/refresh' => 'auth-refresh',
        'POST api/v1/auth/google' => 'auth-google',
        'POST api/v1/auth/password/reset' => 'password-reset',
        'POST api/v1/admin/auth/refresh' => 'admin-refresh',
        'POST api/v1/admin/invitations/accept' => 'admin-invitation',
        'POST api/v1/admin/invitations/code' => 'admin-invitation',
    ];

    /**
     * @return array<string, list<string>> 'METHOD uri' => the limiter names on the route
     */
    private function limiters(): array
    {
        $found = [];

        /** @var LaravelRoute $route */
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }

            $names = collect(app('router')->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware()))
                ->filter(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, ThrottleRequests::class.':'))
                ->map(fn (string $middleware) => substr($middleware, strlen(ThrottleRequests::class) + 1))
                ->values()->all();

            foreach ($route->methods() as $method) {
                if ($method !== 'HEAD') {
                    $found["$method {$route->uri()}"] = $names;
                }
            }
        }

        return $found;
    }

    public function test_every_api_route_has_a_rate_limiter(): void
    {
        $found = $this->limiters();

        $this->assertGreaterThan(30, count($found));
        $this->assertSame([], array_keys(array_filter($found, fn (array $names) => $names === [])), 'API routes without a throttle middleware.');
    }

    public function test_sensitive_unauthenticated_routes_have_their_own_limiter(): void
    {
        $found = $this->limiters();

        foreach (self::STRICT as $route => $limiter) {
            $this->assertContains($limiter, $found[$route] ?? [], "$route needs throttle:$limiter");
        }
    }
}
