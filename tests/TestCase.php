<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Modules\Settings\Settings;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The failover cache lives outside the test database transaction.
        Cache::store('failover')->forget(Settings::CACHE_KEY);
    }
}
