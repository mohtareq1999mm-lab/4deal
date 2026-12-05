<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\AdminBackupCode;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Mail\VerificationCodeMail;
use Tests\TestCase;

class AdminBackupCodesTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password#12345';

    private const NEW_PASSWORD = 'Brand#New#Pass99';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::fake(fn () => Http::response(['success' => true]));
    }

    /** The app instance is shared by all requests of a test; production gets fresh guards per request. */
    private function bearer(string $token): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken($token);
    }

    /** Jumps an hour so the 3 emails per hour limit never gets in the way. */
    private function challenge(Admin $admin, string $password = self::PASSWORD): string
    {
        $this->travel(61)->minutes();

        return $this->postJson('/api/v1/admin/auth/login', [
            'email' => $admin->email, 'password' => $password, 'captcha_token' => 't',
        ])->assertOk()->json('data.challenge_id');
    }

    /**
     * @param  array<string, string>  $credential
     */
    private function verifyWith(string $challenge, array $credential): TestResponse
    {
        return $this->postJson('/api/v1/admin/auth/verify', ['challenge_id' => $challenge] + $credential);
    }

    private function accessToken(Admin $admin, string $password = self::PASSWORD): string
    {
        $challenge = $this->challenge($admin, $password);
        $code = Mail::queued(VerificationCodeMail::class)->last()->code;

        return $this->verifyWith($challenge, ['code' => $code])->assertOk()->json('data.access_token');
    }

    /**
     * Signs in with the email code and sets the new password. Returns the 8 backup codes.
     *
     * @return list<string>
     */
    private function changePassword(Admin $admin): array
    {
        $token = $this->accessToken($admin);

        $codes = $this->bearer($token)->postJson('/api/v1/admin/auth/change-password', [
            'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ])->assertOk()->json('data.backup_codes');

        return $codes;
    }

    public function test_t_c_e1_12_02_first_sign_in_forces_password_change_and_creates_8_backup_codes(): void
    {
        $admin = Admin::factory()->create(['must_change_password' => true]);
        $challenge = $this->challenge($admin);
        $code = Mail::queued(VerificationCodeMail::class)->last()->code;

        $this->verifyWith($challenge, ['code' => $code])->assertOk()->assertJsonPath('data.must_change_password', true);
        $this->assertDatabaseCount('admin_backup_codes', 0);

        $codes = $this->changePassword($admin->refresh());

        $this->assertCount(8, $codes);
        $this->assertCount(8, array_unique($codes));
        $this->assertDatabaseCount('admin_backup_codes', 8);
        $this->assertFalse($admin->fresh()->must_change_password);
        $this->assertTrue(password_verify(self::NEW_PASSWORD, $admin->fresh()->password));
        $this->assertDatabaseMissing('admin_backup_codes', ['code_hash' => $codes[0]]);
    }

    public function test_change_password_needs_sign_in_and_a_strong_confirmed_password(): void
    {
        $this->postJson('/api/v1/admin/auth/change-password', [])->assertUnauthorized();

        $admin = Admin::factory()->create(['must_change_password' => true]);
        $token = $this->accessToken($admin);

        $this->bearer($token)->postJson('/api/v1/admin/auth/change-password', [
            'password' => 'short', 'password_confirmation' => 'short',
        ])->assertStatus(422);
        $this->assertTrue($admin->fresh()->must_change_password);
        $this->assertDatabaseCount('admin_backup_codes', 0);
    }

    public function test_t_c_e1_03_17_backup_code_used_once_and_audited(): void
    {
        $admin = Admin::factory()->create(['must_change_password' => true]);
        $codes = $this->changePassword($admin);

        $this->verifyWith($this->challenge($admin, self::NEW_PASSWORD), ['backup_code' => $codes[0]])
            ->assertOk()->assertJsonStructure(['data' => ['access_token']]);

        $entry = AuditEntry::where('event', 'admin.backup_code_used')->firstOrFail();
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame(1, AdminBackupCode::whereNotNull('used_at')->count());

        $this->verifyWith($this->challenge($admin, self::NEW_PASSWORD), ['backup_code' => $codes[0]])
            ->assertStatus(422)->assertJsonPath('code', 'auth.backup_code_invalid');
        $this->assertSame(1, AuditEntry::where('event', 'admin.backup_code_used')->count());
        $this->assertSame(1, AuditEntry::where('event', 'admin.sign_in_failed')->count());

        $this->verifyWith($this->challenge($admin, self::NEW_PASSWORD), ['backup_code' => $codes[1]])->assertOk();
    }

    public function test_t_c_e1_12_08_backup_code_is_case_insensitive_and_wrong_one_fails(): void
    {
        $admin = Admin::factory()->create(['must_change_password' => true]);
        $codes = $this->changePassword($admin);

        $this->verifyWith($this->challenge($admin, self::NEW_PASSWORD), ['backup_code' => strtolower($codes[2])])->assertOk();
        $this->verifyWith($this->challenge($admin, self::NEW_PASSWORD), ['backup_code' => 'WRONGWRONG'])
            ->assertStatus(422)->assertJsonPath('code', 'auth.backup_code_invalid');
    }

    public function test_t_c_e1_03_09_backup_code_path_respects_expiry_burn_and_attempt_cap(): void
    {
        $admin = Admin::factory()->create(['must_change_password' => true]);
        $codes = $this->changePassword($admin);

        $expired = $this->challenge($admin, self::NEW_PASSWORD);
        $this->travel(11)->minutes();
        $this->verifyWith($expired, ['backup_code' => $codes[0]])->assertStatus(422)->assertJsonPath('code', 'auth.code_expired');
        $this->assertNull(AdminBackupCode::whereNotNull('used_at')->first());

        $burned = $this->challenge($admin, self::NEW_PASSWORD);
        $this->verifyWith($burned, ['backup_code' => 'WRONGWRONG'])->assertJsonPath('code', 'auth.backup_code_invalid');
        $this->verifyWith($burned, ['backup_code' => 'WRONGWRONG'])->assertJsonPath('code', 'auth.backup_code_invalid');
        $this->verifyWith($burned, ['backup_code' => 'WRONGWRONG'])->assertJsonPath('code', 'auth.code_burned');
        $this->verifyWith($burned, ['backup_code' => $codes[0]])->assertStatus(422)->assertJsonPath('code', 'auth.code_burned');
        $this->assertNull(AdminBackupCode::whereNotNull('used_at')->first());
    }

    public function test_verify_needs_a_code_or_a_backup_code(): void
    {
        $this->postJson('/api/v1/admin/auth/verify', ['challenge_id' => 'x'])->assertStatus(422);
    }

    public function test_t_c_e1_12_07_regenerated_backup_codes_replace_old_ones(): void
    {
        $admin = Admin::factory()->create(['must_change_password' => true]);
        $old = $this->changePassword($admin);

        $token = $this->accessToken($admin, self::NEW_PASSWORD);
        $new = $this->bearer($token)->postJson('/api/v1/admin/auth/backup-codes/regenerate')
            ->assertOk()->json('data.backup_codes');

        $this->assertCount(8, $new);
        $this->assertEmpty(array_intersect($old, $new));
        $this->assertDatabaseCount('admin_backup_codes', 8);
        $this->assertSame(1, AuditEntry::where('event', 'admin.backup_codes_regenerated')->count());

        $this->verifyWith($this->challenge($admin, self::NEW_PASSWORD), ['backup_code' => $old[0]])
            ->assertStatus(422)->assertJsonPath('code', 'auth.backup_code_invalid');
        $this->verifyWith($this->challenge($admin, self::NEW_PASSWORD), ['backup_code' => $new[0]])->assertOk();
    }

    public function test_regenerate_needs_sign_in(): void
    {
        $this->postJson('/api/v1/admin/auth/backup-codes/regenerate')->assertUnauthorized();
    }
}
