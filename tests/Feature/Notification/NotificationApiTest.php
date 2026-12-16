<?php

namespace Tests\Feature\Notification;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Notification\Notifications\TestNotification;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * TC-E11-01-02 to TC-E11-01-06: the signed-in user's notification list, unread count and read marks.
 */
class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['status' => UserStatus::Active]);
        $this->withToken(JWTAuth::fromUser($this->user));
    }

    private function notify(User $user, string $message, string $createdAt = 'now'): string
    {
        $user->notify(new TestNotification($message));
        $notification = $user->notifications()->latest('created_at')->latest('id')->first();
        $notification->forceFill(['created_at' => $createdAt])->save();

        return $notification->id;
    }

    public function test_t_c_e11_01_02_list_is_newest_first_and_paged(): void
    {
        $this->notify($this->user, 'old', '-2 days');
        $this->notify($this->user, 'new', '-1 hour');
        $this->notify($this->user, 'mid', '-1 day');
        $this->notify(User::factory()->create(), 'not mine');

        $response = $this->getJson('/api/v1/me/notifications?per_page=2')->assertOk();

        $this->assertSame(['new', 'mid'], array_column(array_column($response->json('data'), 'data'), 'message'));
        $this->assertSame(['page' => 1, 'per_page' => 2, 'total' => 3, 'last_page' => 2], $response->json('meta'));
        $response->assertJsonPath('data.0.read_at', null);
        $this->getJson('/api/v1/me/notifications?per_page=2&page=2')->assertOk()->assertJsonPath('data.0.data.message', 'old');
    }

    public function test_t_c_e11_01_03_unread_count_matches_unread_notifications(): void
    {
        $this->notify($this->user, 'a');
        $this->notify($this->user, 'b');
        $this->notify(User::factory()->create(), 'not mine');
        $this->user->notifications()->first()->markAsRead();

        $this->getJson('/api/v1/me/notifications/unread-count')->assertOk()->assertJsonPath('data.unread', 1);
    }

    public function test_t_c_e11_01_04_mark_one_read_lowers_the_count_by_one(): void
    {
        $id = $this->notify($this->user, 'a');
        $this->notify($this->user, 'b');

        $this->postJson("/api/v1/me/notifications/$id/read")->assertOk()->assertJsonPath('data.id', $id);

        $this->assertNotNull($this->user->notifications()->find($id)->read_at);
        $this->getJson('/api/v1/me/notifications/unread-count')->assertJsonPath('data.unread', 1);
    }

    public function test_t_c_e11_01_05_mark_all_read_sets_the_count_to_zero(): void
    {
        $this->notify($this->user, 'a');
        $this->notify($this->user, 'b');
        $other = User::factory()->create();
        $this->notify($other, 'not mine');

        $this->postJson('/api/v1/me/notifications/read-all')->assertOk();

        $this->getJson('/api/v1/me/notifications/unread-count')->assertJsonPath('data.unread', 0);
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_t_c_e11_01_06_another_users_notification_answers_404(): void
    {
        $id = $this->notify(User::factory()->create(), 'not mine');

        $this->postJson("/api/v1/me/notifications/$id/read")->assertNotFound()->assertJsonPath('code', 'http.not_found');
        $this->postJson('/api/v1/me/notifications/'.fake()->uuid().'/read')->assertNotFound();
        $this->assertDatabaseHas('notifications', ['id' => $id, 'read_at' => null]);
    }

    public function test_the_routes_need_a_signed_in_user(): void
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withHeader('Authorization', '');

        $this->getJson('/api/v1/me/notifications')->assertUnauthorized();
    }
}
