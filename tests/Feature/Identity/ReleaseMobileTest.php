<?php

namespace Tests\Feature\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Events\MobileReleased;
use Modules\Identity\Mail\AccountNoticeMail;
use Modules\Identity\Models\User;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReleaseMobileTest extends TestCase
{
    use RefreshDatabase;

    private const MOBILE = '+201012345678';

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync')->assertSuccessful();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function as(array $permissions): static
    {
        $role = Role::create(['name' => 'دور '.fake()->unique()->numerify('####'), 'guard_name' => 'admin']);
        $role->syncPermissions($permissions);
        $admin = Admin::factory()->create()->assignRole($role);

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    private function user(UserStatus $status = UserStatus::Active): User
    {
        return User::factory()->create(['mobile' => self::MOBILE, 'status' => $status, 'locale' => 'en']);
    }

    public function test_t_c_e1_01_18_release_mobile_requires_permission_and_is_audited(): void
    {
        $user = $this->user();

        $this->as(['users.view'])->postJson("/api/v1/admin/users/{$user->id}/release-mobile")->assertForbidden();
        $this->assertSame(self::MOBILE, $user->refresh()->mobile);

        $this->as(['users.release_mobile'])->postJson("/api/v1/admin/users/{$user->id}/release-mobile")
            ->assertOk()->assertJsonPath('data.mobile', null);

        $entry = AuditEntry::where('event', 'user.mobile_released')->sole();
        $this->assertTrue($entry->subject->is($user));
    }

    public function test_t_c_e1_01_19_release_frees_number_emails_user_and_raises_event(): void
    {
        Mail::fake();
        Event::fake([MobileReleased::class]);
        $pending = $this->user(UserStatus::Pending);

        $this->as(['users.release_mobile'])->postJson("/api/v1/admin/users/{$pending->id}/release-mobile")->assertOk();

        Event::assertDispatched(MobileReleased::class, fn (MobileReleased $event) => $event->user->is($pending) && $event->mobile === self::MOBILE);
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $mail) => $mail->notice === 'mobile_released' && $mail->locale === 'en' && $mail->hasTo($pending->email));
        $this->assertNull($pending->refresh()->mobile);
        $this->assertFalse($pending->hasMobile());
        $this->assertSame(self::MOBILE, User::factory()->create(['mobile' => self::MOBILE])->mobile);
    }

    public function test_t_c_e1_01_19_release_refused_for_suspended_or_numberless_accounts(): void
    {
        $suspended = $this->user(UserStatus::Suspended);
        $numberless = User::factory()->create(['mobile' => null]);

        $this->as(['users.release_mobile'])->postJson("/api/v1/admin/users/{$suspended->id}/release-mobile")->assertStatus(409);
        $this->as(['users.release_mobile'])->postJson("/api/v1/admin/users/{$numberless->id}/release-mobile")->assertStatus(409);
        $this->assertSame(self::MOBILE, $suspended->refresh()->mobile);
    }
}
