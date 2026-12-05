<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Admin\Models\Admin;
use Modules\Identity\Actions\IssueTokens;
use Modules\Identity\Mail\PasswordChangedMail;
use Modules\Identity\Models\RefreshToken;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'Brand#New#Pass99';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->artisan('permissions:sync')->assertSuccessful();
    }

    private function actingAsAdmin(Admin $admin): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken(JWTAuth::fromUser($admin));
    }

    private function adminWithViewPermission(bool $mustChange): Admin
    {
        $role = Role::create(['name' => 'دور اختبار', 'guard_name' => 'admin']);
        $role->syncPermissions(['admins.view']);

        return Admin::factory()->create(['must_change_password' => $mustChange])->assignRole($role);
    }

    public function test_must_change_password_blocks_every_admin_route_except_the_allow_list(): void
    {
        $admin = $this->adminWithViewPermission(true);

        $this->actingAsAdmin($admin)->getJson('/api/v1/admin/admins')
            ->assertForbidden()->assertJsonPath('code', 'auth.password_change_required');
        $this->actingAsAdmin($admin)->getJson('/api/v1/admin/audit-logs')->assertJsonPath('code', 'auth.password_change_required');
        $this->actingAsAdmin($admin)->getJson('/api/v1/admin/settings')->assertJsonPath('code', 'auth.password_change_required');
        $this->actingAsAdmin($admin)->postJson('/api/v1/admin/auth/backup-codes/regenerate')->assertJsonPath('code', 'auth.password_change_required');

        $this->actingAsAdmin($admin)->getJson('/api/v1/admin/me/permissions')->assertOk();
        $this->actingAsAdmin($admin)->postJson('/api/v1/admin/auth/change-password', [
            'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ])->assertOk();

        $this->actingAsAdmin($admin)->getJson('/api/v1/admin/admins')->assertOk();
    }

    public function test_t_c_e1_03_08_admin_password_change_signs_out_other_sessions_and_emails_a_notice(): void
    {
        $admin = $this->adminWithViewPermission(false);
        $current = app(IssueTokens::class)->handle('admin', $admin)->refreshToken;
        $other = app(IssueTokens::class)->handle('admin', $admin)->refreshToken;

        $this->actingAsAdmin($admin)->withCredentials()->withUnencryptedCookie('admin_refresh', $current)
            ->postJson('/api/v1/admin/auth/change-password', ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertOk();

        $this->assertNull(RefreshToken::where('token_hash', RefreshToken::hash($current))->firstOrFail()->revoked_at);
        $this->assertNotNull(RefreshToken::where('token_hash', RefreshToken::hash($other))->firstOrFail()->revoked_at);
        Mail::assertQueued(PasswordChangedMail::class, fn (PasswordChangedMail $mail) => $mail->hasTo($admin->email));
    }
}
