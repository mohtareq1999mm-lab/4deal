<?php

namespace Tests\Feature\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Mail\PasswordChangedMail;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Models\RefreshToken;
use Modules\Identity\Models\User;
use Modules\Identity\Models\VerificationCode;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_PASSWORD = 'kT7#vq91zLm';

    private const NEW_PASSWORD = 'Zx4$wn82pQr';

    private bool $captchaPasses = true;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Mail::fake();
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response(''),
            '*' => fn () => Http::response(['success' => $this->captchaPasses]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function user(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['mobile' => '+201012345678', 'password' => self::OLD_PASSWORD, 'status' => UserStatus::Active]);
    }

    private function forgot(string $email, ?string $captcha = 'ok'): TestResponse
    {
        return $this->postJson('/api/v1/auth/password/forgot', ['email' => $email, 'captcha_token' => $captcha]);
    }

    private function reset(string $email, string $code, string $password = self::NEW_PASSWORD): TestResponse
    {
        return $this->postJson('/api/v1/auth/password/reset', ['email' => $email, 'code' => $code, 'password' => $password]);
    }

    private function sentCode(): string
    {
        return Mail::queued(VerificationCodeMail::class)->last()->code;
    }

    private function wrongCode(string $code): string
    {
        return $code === '000000' ? '000001' : '000000';
    }

    public function test_t_c_e1_03_12_recovery_wrong_expired_reused_codes(): void
    {
        $user = $this->user();
        $this->forgot($user->email)->assertNoContent();
        $code = $this->sentCode();

        $this->reset($user->email, $this->wrongCode($code))->assertStatus(422)->assertJsonPath('code', 'auth.code_invalid');

        $this->reset($user->email, $code)->assertNoContent();
        $this->reset($user->email, $code, 'Mn5%ty93vBc')->assertStatus(422)->assertJsonPath('code', 'auth.code_invalid');

        $this->forgot($user->email)->assertStatus(429);
        $this->travel(2)->minutes();
        $this->forgot($user->email)->assertNoContent();
        $this->travel(11)->minutes();
        $this->reset($user->email, $this->sentCode())->assertStatus(422)->assertJsonPath('code', 'auth.code_expired');
    }

    public function test_t_c_e1_03_13_recovery_same_answer_for_unknown_email(): void
    {
        $user = $this->user();

        $known = $this->forgot($user->email);
        $unknown = $this->forgot('nobody@example.com');

        $this->assertSame($known->status(), $unknown->status());
        $this->assertSame($known->getContent(), $unknown->getContent());
        Mail::assertQueuedCount(1);

        $this->forgot('nobody@example.com')->assertStatus(429);
        $this->forgot($user->email)->assertStatus(429);
        $this->reset('nobody@example.com', '123456')->assertStatus(422)->assertJsonPath('code', 'auth.code_invalid');
    }

    public function test_t_c_e1_03_13_pending_and_suspended_accounts_get_no_code(): void
    {
        $pending = $this->user(['status' => UserStatus::Pending, 'email' => 'p@example.com', 'mobile' => '+201012345679']);
        $suspended = $this->user(['status' => UserStatus::Suspended, 'email' => 's@example.com', 'mobile' => '+201012345680']);

        $this->forgot($pending->email)->assertNoContent();
        $this->forgot($suspended->email)->assertNoContent();

        Mail::assertNothingQueued();
    }

    public function test_t_c_e1_03_14_recovery_needs_valid_code_and_captcha(): void
    {
        $user = $this->user();

        $this->captchaPasses = false;
        $this->forgot($user->email)->assertStatus(422)->assertJsonPath('code', 'auth.captcha_failed');
        $this->forgot($user->email, null)->assertStatus(422);
        Mail::assertNothingQueued();
        $this->assertSame(0, VerificationCode::count());

        $this->captchaPasses = true;
        $this->forgot($user->email)->assertNoContent();
        $code = $this->sentCode();

        $this->reset($user->email, $this->wrongCode($code))->assertStatus(422);
        $this->assertTrue(password_verify(self::OLD_PASSWORD, $user->fresh()->password));

        $this->reset($user->email, $code, 'short')->assertStatus(422)->assertJsonValidationErrors('password');
        $this->reset($user->email, $code)->assertNoContent();
        $this->assertTrue(password_verify(self::NEW_PASSWORD, $user->fresh()->password));
    }

    public function test_t_c_e1_03_15_password_change_revokes_other_sessions_and_notifies(): void
    {
        $user = $this->user();
        $access = $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => self::OLD_PASSWORD])->assertOk()->json('data.access_token');
        $this->travel(2)->seconds();

        $this->forgot($user->email)->assertNoContent();
        $this->reset($user->email, $this->sentCode())->assertNoContent();

        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());
        $this->assertNotNull($user->fresh()->tokens_valid_after);
        Mail::assertQueued(PasswordChangedMail::class, fn (PasswordChangedMail $mail) => $mail->hasTo($user->email));

        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken($access)->postJson('/api/v1/auth/logout')->assertStatus(401);

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => self::NEW_PASSWORD])->assertOk();
    }

    public function test_t_c_e1_03_15_google_only_account_creates_first_password(): void
    {
        $user = $this->user(['password' => null]);
        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'whatever'])->assertJsonPath('code', 'auth.google_only_account');

        $this->forgot($user->email)->assertNoContent();
        $this->reset($user->email, $this->sentCode())->assertNoContent();

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => self::NEW_PASSWORD])->assertOk();
    }
}
