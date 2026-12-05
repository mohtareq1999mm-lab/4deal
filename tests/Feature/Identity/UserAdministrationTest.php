<?php

namespace Tests\Feature\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\RefreshToken;
use Modules\Identity\Models\User;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'kT7#vq91zLm';

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
    }

    private function bearer(string $token): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken($token);
    }

    private function as(Admin $admin): static
    {
        return $this->bearer(JWTAuth::fromUser($admin));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions): Admin
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);

        return Admin::factory()->create()->assignRole($role);
    }

    private function user(UserStatus $status = UserStatus::Active, string $mobile = '+201012345678'): User
    {
        return User::factory()->create(['mobile' => $mobile, 'password' => self::PASSWORD, 'status' => $status]);
    }

    public function test_t_c_e1_11_01_actions_need_their_own_permissions(): void
    {
        $user = $this->user();
        $viewer = $this->adminWith(['users.view']);
        $suspender = $this->adminWith(['users.suspend']);
        $activator = $this->adminWith(['users.activate']);

        $this->as($viewer)->postJson("/api/v1/admin/users/{$user->id}/suspend", ['reason' => 'abuse'])->assertForbidden();
        $this->as($viewer)->postJson("/api/v1/admin/users/{$user->id}/reactivate")->assertForbidden();
        $this->as($suspender)->getJson('/api/v1/admin/users')->assertForbidden();
        $this->as($suspender)->postJson("/api/v1/admin/users/{$user->id}/reactivate")->assertForbidden();
        $this->as($activator)->postJson("/api/v1/admin/users/{$user->id}/suspend", ['reason' => 'abuse'])->assertForbidden();

        $this->as($suspender)->postJson("/api/v1/admin/users/{$user->id}/suspend", ['reason' => 'abuse'])->assertOk();
        $this->as($activator)->postJson("/api/v1/admin/users/{$user->id}/reactivate")->assertOk();
    }

    public function test_t_c_e1_11_02_suspend_requires_reason(): void
    {
        $user = $this->user();
        $admin = $this->adminWith(['users.suspend']);

        $this->as($admin)->postJson("/api/v1/admin/users/{$user->id}/suspend")
            ->assertUnprocessable()->assertJsonPath('code', 'validation.failed');
        $this->assertSame(UserStatus::Active, $user->refresh()->status);
    }

    public function test_t_c_e1_11_03_suspended_user_refused_within_1_minute(): void
    {
        $user = $this->user();
        $access = $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => self::PASSWORD])->assertOk()->json('data.access_token');
        $admin = $this->adminWith(['users.suspend']);

        $this->as($admin)->postJson("/api/v1/admin/users/{$user->id}/suspend", ['reason' => 'abuse'])->assertOk();

        $this->travel(59)->seconds();
        $this->bearer($access)->postJson('/api/v1/auth/logout')->assertForbidden()->assertJsonPath('code', 'auth.account_suspended');
        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());
        $this->assertNotNull($user->refresh()->tokens_valid_after);
    }

    public function test_t_c_e1_11_04_suspension_message_only_after_correct_password(): void
    {
        $user = $this->user(UserStatus::Suspended);

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'wrong'])->assertUnauthorized()->assertJsonPath('code', 'auth.invalid_credentials');
        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => self::PASSWORD])->assertForbidden()->assertJsonPath('code', 'auth.account_suspended');
    }

    public function test_t_c_e1_11_05_reactivated_user_can_sign_in(): void
    {
        $user = $this->user(UserStatus::Suspended);
        $admin = $this->adminWith(['users.activate']);

        $this->as($admin)->postJson("/api/v1/admin/users/{$user->id}/reactivate")
            ->assertOk()->assertJsonPath('data.status', 'active');
        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => self::PASSWORD])->assertOk();
    }

    public function test_t_c_e1_11_06_suspend_and_reactivate_are_audited_with_reason(): void
    {
        $user = $this->user();
        $admin = $this->adminWith(['users.suspend', 'users.activate']);

        $this->as($admin)->postJson("/api/v1/admin/users/{$user->id}/suspend", ['reason' => 'spam ads'])->assertOk();
        $this->as($admin)->postJson("/api/v1/admin/users/{$user->id}/reactivate")->assertOk();

        $suspended = AuditEntry::where('event', 'user.suspended')->sole();
        $this->assertSame('spam ads', $suspended->reason);
        $this->assertSame($admin->id, (int) $suspended->actor_id);
        $this->assertTrue($suspended->subject->is($user));
        $this->assertSame(1, AuditEntry::where('event', 'user.reactivated')->count());
    }

    public function test_t_c_e1_11_07_users_list_search_filter_and_details(): void
    {
        $active = $this->user(UserStatus::Active, '+201011111111');
        $suspended = $this->user(UserStatus::Suspended, '+201022222222');
        $this->user(UserStatus::Pending, '+201033333333');
        $viewer = $this->adminWith(['users.view']);
        $list = fn (string $query) => $this->as($viewer)->getJson('/api/v1/admin/users'.$query)->assertOk()->json('data.*.id');

        $this->assertCount(3, $list(''));
        $this->assertSame([$suspended->id], $list('?status=suspended'));
        $this->assertSame([$active->id], $list('?search='.urlencode($active->email)));
        $this->assertSame([$suspended->id], $list('?search=%2B201022222222'));
        $this->as($viewer)->getJson('/api/v1/admin/users?status=bogus')->assertUnprocessable();

        $this->as($viewer)->getJson("/api/v1/admin/users/{$active->id}")
            ->assertOk()->assertJsonPath('data.email', $active->email)->assertJsonPath('data.status', 'active')
            ->assertJsonMissingPath('data.password');
        $this->as($viewer)->getJson('/api/v1/admin/users/999999')->assertNotFound();
    }
}
