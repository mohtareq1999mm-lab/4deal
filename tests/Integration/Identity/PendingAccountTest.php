<?php

namespace Tests\Integration\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Jobs\PurgeExpiredPendingUsers;
use Modules\Identity\Models\User;
use Tests\TestCase;

class PendingAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e1_01_14_pending_account_purged_after_48_hours(): void
    {
        $old = User::factory()->pending()->create(['email' => 'old@example.com', 'mobile' => '+201012345678']);
        $active = User::factory()->create();

        $this->travel(49)->hours();
        $fresh = User::factory()->pending()->create(['email' => 'fresh@example.com']);

        PurgeExpiredPendingUsers::dispatchSync();

        $this->assertModelMissing($old);
        $this->assertModelExists($fresh);
        $this->assertModelExists($active);

        $this->assertModelExists(User::factory()->create(['email' => 'old@example.com', 'mobile' => '+201012345678']));
    }
}
