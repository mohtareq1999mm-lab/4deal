<?php

namespace Tests\Integration\Notification;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Models\User;
use Modules\Notification\Notifications\TestNotification;
use Tests\TestCase;

/**
 * TC-E11-01-01: a notification is stored for its user, unread.
 */
class NotificationStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e11_01_01_notification_is_stored_for_its_user_unread(): void
    {
        $user = User::factory()->create();

        $user->notify(new TestNotification('Hello'));

        $stored = $user->notifications()->sole();
        $this->assertSame(TestNotification::class, $stored->type);
        $this->assertEquals(['message' => 'Hello'], $stored->data);
        $this->assertNull($stored->read_at);
        $this->assertSame(1, $user->unreadNotifications()->count());
    }
}
