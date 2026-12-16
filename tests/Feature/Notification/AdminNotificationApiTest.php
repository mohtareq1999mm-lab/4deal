<?php

namespace Tests\Feature\Notification;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Modules\Admin\Models\Admin;
use Modules\Identity\Models\User;
use Modules\Notification\Notifications\AccountNotification;
use Modules\Notification\Notifications\TestNotification;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * TC-E5-03-09 and TC-E5-03-10 (D20): the signed-in Admin's own in-app notifications.
 */
class AdminNotificationApiTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::factory()->create();
        $this->withToken(JWTAuth::fromUser($this->admin));
    }

    private function notify(Admin|User $notifiable, string $message, string $createdAt = 'now'): string
    {
        $notifiable->notify(new TestNotification($message));
        $notification = $notifiable->notifications()->latest('created_at')->latest('id')->first();
        $notification->forceFill(['created_at' => $createdAt])->save();

        return $notification->id;
    }

    public function test_t_c_e5_03_09_admin_lists_counts_and_reads_own_notifications(): void
    {
        $this->notify($this->admin, 'old', '-1 day');
        $id = $this->notify($this->admin, 'new', '-1 hour');
        $this->notify($this->admin, 'other');
        $this->notify(Admin::factory()->create(), 'not mine');
        $this->notify(User::factory()->create(), 'a user, same numeric id maybe');

        $list = $this->getJson('/api/v1/admin/notifications?per_page=2')->assertOk();
        $this->assertSame(['other', 'new'], array_column(array_column($list->json('data'), 'data'), 'message'));
        $this->assertSame(['page' => 1, 'per_page' => 2, 'total' => 3, 'last_page' => 2], $list->json('meta'));
        $list->assertJsonPath('data.0.read_at', null);

        $this->getJson('/api/v1/admin/notifications/unread-count')->assertOk()->assertJsonPath('data.unread', 3);

        $this->postJson("/api/v1/admin/notifications/$id/read")->assertOk()->assertJsonPath('data.id', $id);
        $this->getJson('/api/v1/admin/notifications/unread-count')->assertJsonPath('data.unread', 2);

        $this->postJson('/api/v1/admin/notifications/read-all')->assertOk();
        $this->getJson('/api/v1/admin/notifications/unread-count')->assertJsonPath('data.unread', 0);
        $this->assertSame(1, Admin::query()->where('id', '!=', $this->admin->id)->first()->unreadNotifications()->count());
    }

    public function test_t_c_e5_03_10_another_admins_notification_gets_404(): void
    {
        $id = $this->notify(Admin::factory()->create(), 'not mine');

        $this->postJson("/api/v1/admin/notifications/$id/read")->assertNotFound()->assertJsonPath('code', 'http.not_found');
        $this->postJson('/api/v1/admin/notifications/'.fake()->uuid().'/read')->assertNotFound();
        $this->assertDatabaseHas('notifications', ['id' => $id, 'read_at' => null]);
    }

    public function test_an_admin_is_a_recipient_of_the_shared_account_notification(): void
    {
        $this->admin->notifyNow(new class extends AccountNotification
        {
            public function via(object $notifiable): array
            {
                return ['database'];
            }

            protected function event(): string
            {
                return 'payment_request_received';
            }

            protected function mailable(string $locale): Mailable
            {
                return new Mailable;
            }

            protected function params(): array
            {
                return ['amount' => 100];
            }
        });

        $this->getJson('/api/v1/admin/notifications')->assertOk()
            ->assertJsonPath('data.0.data.event', 'payment_request_received')
            ->assertJsonPath('data.0.data.params.amount', 100);
    }

    public function test_the_routes_need_a_signed_in_admin(): void
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withHeader('Authorization', '');

        $this->getJson('/api/v1/admin/notifications')->assertUnauthorized();
    }
}
