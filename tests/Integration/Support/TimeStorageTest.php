<?php

namespace Tests\Integration\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Tests\TestCase;

class TimeStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_t_c_e1_08_01_timestamps_are_stored_in_utc(): void
    {
        // 02:00 in Cairo (summer, UTC+3) is 23:00 UTC the day before.
        Carbon::setTestNow(Carbon::parse('2026-06-01 02:00:00', 'Africa/Cairo'));

        $user = User::factory()->create();

        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('2026-05-31 23:00:00', DB::table('users')->where('id', $user->id)->value('created_at'));
        $this->assertSame('UTC', $user->fresh()->created_at->timezoneName);
    }
}
