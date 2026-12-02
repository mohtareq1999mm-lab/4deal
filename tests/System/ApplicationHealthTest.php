<?php

namespace Tests\System;

use Tests\TestCase;

class ApplicationHealthTest extends TestCase
{
    public function test_health_endpoint_reports_the_application_is_up(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_application_runs_in_the_testing_environment_with_an_app_key(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertNotEmpty(config('app.key'));
    }
}
