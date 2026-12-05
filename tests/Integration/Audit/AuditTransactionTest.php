<?php

namespace Tests\Integration\Audit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Audit\Actions\AuditLogger;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Models\User;
use RuntimeException;
use Tests\TestCase;

class AuditTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e1_05_05_rolled_back_action_leaves_no_entry(): void
    {
        $admin = User::factory()->create();

        try {
            DB::transaction(function () use ($admin) {
                app(AuditLogger::class)->log('role.deleted', $admin, actor: $admin);
                throw new RuntimeException('action failed');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, AuditEntry::count());

        DB::transaction(fn () => app(AuditLogger::class)->log('role.deleted', $admin, actor: $admin));
        $this->assertSame(1, AuditEntry::count());
    }
}
