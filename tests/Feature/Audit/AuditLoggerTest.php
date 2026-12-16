<?php

namespace Tests\Feature\Audit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Modules\Admin\Models\Admin;
use Modules\Audit\Actions\AuditLogger;
use Modules\Audit\Enums\ActorType;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Models\User;
use Tests\TestCase;

class AuditLoggerTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e1_05_03_entry_has_actor_snapshot_target_values_reason_ip_device(): void
    {
        $this->app->instance('request', Request::create('/', 'POST', server: [
            'REMOTE_ADDR' => '203.0.113.9',
            'HTTP_USER_AGENT' => 'TestBrowser/1.0',
        ]));
        $admin = Admin::factory()->create(['name' => 'Old Name', 'email' => 'boss@gmail.com']);
        $target = User::factory()->create(['email' => 'victim@gmail.com']);

        app(AuditLogger::class)->log(
            'account.suspended',
            $target,
            old: ['email' => 'victim@gmail.com', 'status' => 'active', 'password' => 'x'],
            new: ['status' => 'suspended'],
            reason: 'spam',
            actor: $admin,
        );
        $admin->update(['name' => 'New Name']);

        $entry = AuditEntry::firstOrFail();
        $this->assertSame(ActorType::Admin->value, $entry->actor_type);
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame('Old Name', $entry->actor_name);
        $this->assertSame('boss@gmail.com', $entry->actor_email);
        $this->assertSame('account.suspended', $entry->event);
        $this->assertSame($target->getMorphClass(), $entry->subject_type);
        $this->assertEquals($target->id, $entry->subject_id);
        $this->assertSame('spam', $entry->reason);
        $this->assertSame('203.0.113.9', $entry->ip);
        $this->assertSame('TestBrowser/1.0', $entry->device);
        $this->assertNotNull($entry->created_at);
        $this->assertEquals(['البريد الإلكتروني' => 'v***@gmail.com', 'الحالة' => 'active'], $entry->properties['old']);
        $this->assertEquals(['الحالة' => 'suspended'], $entry->properties['new']);
    }

    public function test_system_job_entry_has_system_actor(): void
    {
        app(AuditLogger::class)->log('subscription.expired');

        $entry = AuditEntry::firstOrFail();
        $this->assertSame(ActorType::System->value, $entry->actor_type);
        $this->assertNull($entry->actor_id);
    }
}
