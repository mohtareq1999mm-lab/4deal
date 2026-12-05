<?php

namespace Tests;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Modules\Settings\Settings;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The failover cache lives outside the test database transaction.
        // Unit tests do not migrate, so the database cache table may not exist yet.
        try {
            Cache::store('failover')->forget(Settings::CACHE_KEY);
        } catch (QueryException) {
        }
    }
}
