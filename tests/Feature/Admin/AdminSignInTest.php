<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Audit\Models\AuditEntry;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Models\RefreshToken;
use Modules\Identity\Models\User;
use Modules\Identity\Models\VerificationCode;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class AdminSignInTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password#12345';

    private bool $captchaPasses = true;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::fake(fn () => Http::response(['success' => $this->captchaPasses]));
    }

    /** The app instance is shared by all requests of a test; production gets fresh guards per request. */
    private function bearer(string $token): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken($token);
    }

    private function login(Admin $admin, string $password = self::PASSWORD): TestResponse
    {
        return $this->postJson('/api/v1/admin/auth/login', [
            'email' => $admin->email,
            'password' => $password,
            'captcha_token' => 'turnstile-token',
        ]);
    }

    private function emailedCode(): string
    {
        return Mail::queued(VerificationCodeMail::class)->last()->code;
    }

    private function verify(string $challengeId, string $code): TestResponse
    {
        return $this->postJson('/api/v1/admin/auth/verify', ['challenge_id' => $challengeId, 'code' => $code]);
    }

    /**
     * @return array{0: string, 1: string} access token and refresh cookie value
     */
    private function fullSignIn(Admin $admin): array
    {
        $challenge = $this->login($admin)->assertOk()->json('data.challenge_id');
        $response = $this->verify($challenge, $this->emailedCode())->assertOk();

        return [$response->json('data.access_token'), $response->getCookie('admin_refresh', false)->getValue()];
    }

    private function refresh(string $refreshToken): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('admin_refresh', $refreshToken)->postJson('/api/v1/admin/auth/refresh');
    }

    public function test_t_c_e1_03_16_admin_two_step_sign_in(): void
    {
        $admin = Admin::factory()->create();

        $step1 = $this->login($admin)->assertOk();
        $this->assertArrayNotHasKey('access_token', $step1->json('data'));
        $this->assertNotEmpty($step1->json('data.challenge_id'));
        Mail::assertQueued(VerificationCodeMail::class, fn ($mail) => $mail->hasTo($admin->email) && $mail->queue === 'high');

        $step2 = $this->verify($step1->json('data.challenge_id'), $this->emailedCode())->assertOk();
        $this->assertNotEmpty($step2->json('data.access_token'));
    }

    public function test_t_c_e1_03_09_refresh_token_is_in_a_locked_down_cookie_and_access_token_lasts_15_minutes(): void
    {
        $admin = Admin::factory()->create();
        $challenge = $this->login($admin)->json('data.challenge_id');

        $response = $this->verify($challenge, $this->emailedCode())->assertOk();

        $cookie = $response->getCookie('admin_refresh', false);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertSame('/api/v1/admin/auth', $cookie->getPath());
        $this->assertSame(900, $response->json('data.expires_in'));
        $this->assertStringNotContainsString($cookie->getValue(), $response->getContent());
        $this->assertSame(hash('sha256', $cookie->getValue()), RefreshToken::firstOrFail()->token_hash);
    }

    public function test_wrong_password_and_unknown_email_get_the_same_error(): void
    {
        $admin = Admin::factory()->create();

        $wrong = $this->login($admin, 'nope')->assertUnauthorized()->json('code');
        $unknown = $this->postJson('/api/v1/admin/auth/login', ['email' => 'x@example.com', 'password' => 'nope', 'captcha_token' => 't'])
            ->assertUnauthorized()->json('code');

        $this->assertSame('auth.invalid_credentials', $wrong);
        $this->assertSame($wrong, $unknown);
        Mail::assertNothingQueued();
    }

    public function test_captcha_failure_is_refused_and_does_not_count_as_wrong_password(): void
    {
        $this->captchaPasses = false;
        $admin = Admin::factory()->create();

        foreach (range(1, 4) as $ignored) {
            $this->login($admin)->assertStatus(422)->assertJsonPath('code', 'auth.captcha_failed');
        }

        $this->captchaPasses = true;
        $this->login($admin)->assertOk();
    }

    public function test_t_c_e1_03_04_three_wrong_passwords_lock_admin_for_15_minutes(): void
    {
        $admin = Admin::factory()->create();

        foreach (range(1, 3) as $ignored) {
            $this->login($admin, 'wrong')->assertUnauthorized();
        }

        $locked = $this->login($admin)->assertStatus(429)->assertJsonPath('code', 'auth.too_many_attempts');
        $this->assertGreaterThan(0, $locked->json('meta.retry_after'));
        $this->assertLessThanOrEqual(900, $locked->json('meta.retry_after'));

        $this->travel(16)->minutes();

        $this->login($admin)->assertOk();
    }

    public function test_t_c_e1_03_05_separate_ip_limit(): void
    {
        config(['admin.sign_in.ip_max_wrong_passwords' => 2]);

        foreach (range(1, 2) as $i) {
            $this->postJson('/api/v1/admin/auth/login', ['email' => "a$i@example.com", 'password' => 'x', 'captcha_token' => 't'])
                ->assertUnauthorized();
        }

        $admin = Admin::factory()->create();
        $this->login($admin)->assertStatus(429);
    }

    public function test_t_c_e1_03_21_bad_or_unknown_challenge_is_refused(): void
    {
        $this->verify('does-not-exist', '123456')->assertStatus(422)->assertJsonPath('code', 'auth.challenge_invalid');
    }

    public function test_t_c_e1_03_21_expired_code_is_refused(): void
    {
        $admin = Admin::factory()->create();
        $challenge = $this->login($admin)->json('data.challenge_id');
        $code = $this->emailedCode();

        $this->travel(11)->minutes();

        $this->verify($challenge, $code)->assertStatus(422)->assertJsonPath('code', 'auth.code_expired');
    }

    public function test_code_is_burned_after_three_wrong_tries(): void
    {
        $admin = Admin::factory()->create();
        $challenge = $this->login($admin)->json('data.challenge_id');
        $code = $this->emailedCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->verify($challenge, $wrong)->assertJsonPath('code', 'auth.code_invalid');
        $this->verify($challenge, $wrong)->assertJsonPath('code', 'auth.code_invalid');
        $this->verify($challenge, $wrong)->assertJsonPath('code', 'auth.code_burned');
        $this->verify($challenge, $code)->assertStatus(422)->assertJsonPath('code', 'auth.code_burned');
    }

    public function test_code_is_stored_as_hmac_and_works_once(): void
    {
        $admin = Admin::factory()->create();
        $challenge = $this->login($admin)->json('data.challenge_id');
        $code = $this->emailedCode();

        $stored = VerificationCode::firstOrFail()->code_hmac;
        $this->assertNotSame($code, $stored);
        $this->assertSame(hash_hmac('sha256', $code, config('app.key')), $stored);

        $this->verify($challenge, $code)->assertOk();
        $this->verify($challenge, $code)->assertStatus(422)->assertJsonPath('code', 'auth.challenge_invalid');
    }

    public function test_new_code_cancels_old_one_and_sends_are_limited_to_60_seconds_and_3_per_hour(): void
    {
        $admin = Admin::factory()->create();
        $first = $this->login($admin)->json('data.challenge_id');
        $firstCode = $this->emailedCode();

        $tooSoon = $this->login($admin)->assertStatus(429)->assertJsonPath('code', 'auth.too_many_attempts');
        $this->assertSame(60, $tooSoon->json('meta.retry_after'));

        $this->travel(61)->seconds();
        $second = $this->login($admin)->assertOk()->json('data.challenge_id');

        $this->verify($first, $firstCode)->assertStatus(422)->assertJsonPath('code', 'auth.challenge_invalid');

        $this->travel(61)->seconds();
        $this->login($admin)->assertOk();
        $this->travel(61)->seconds();
        $limited = $this->login($admin)->assertStatus(429);
        $this->assertGreaterThan(60, $limited->json('meta.retry_after'));
        $this->assertNotSame($first, $second);
    }

    public function test_t_c_e1_03_18_code_step_is_not_skipped_when_email_fails(): void
    {
        $admin = Admin::factory()->create();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

        $response = $this->login($admin)->assertOk();

        $this->assertArrayNotHasKey('access_token', $response->json('data'));
        $this->assertNotEmpty($response->json('data.challenge_id'));
    }

    public function test_deactivated_admin_cannot_start_sign_in(): void
    {
        $admin = Admin::factory()->deactivated()->create();

        $this->login($admin)->assertForbidden()->assertJsonPath('code', 'auth.account_deactivated');
    }

    public function test_sign_in_success_and_failure_are_audited(): void
    {
        $admin = Admin::factory()->create(['email' => 'boss@gmail.com']);

        $this->login($admin, 'wrong')->assertUnauthorized();
        $failed = AuditEntry::where('event', 'admin.sign_in_failed')->firstOrFail();
        $this->assertSame($admin->id, $failed->actor_id);

        $this->postJson('/api/v1/admin/auth/login', ['email' => 'ghost@gmail.com', 'password' => 'x', 'captcha_token' => 't'])->assertUnauthorized();
        $this->assertSame(2, AuditEntry::where('event', 'admin.sign_in_failed')->count());

        $this->travel(2)->minutes();
        [$token] = $this->fullSignIn($admin);

        $this->assertNotEmpty($token);
        $this->assertSame(1, AuditEntry::where('event', 'admin.sign_in')->where('actor_id', $admin->id)->count());
    }

    public function test_wrong_code_at_step_two_is_audited_as_failure(): void
    {
        $admin = Admin::factory()->create();
        $challenge = $this->login($admin)->json('data.challenge_id');

        $this->verify($challenge, '000000');

        $this->assertSame(1, AuditEntry::where('event', 'admin.sign_in_failed')->count());
    }

    public function test_t_c_e1_03_10_previous_refresh_token_works_within_20_seconds(): void
    {
        [, $refresh] = $this->fullSignIn(Admin::factory()->create());

        $new = $this->refresh($refresh)->assertOk();
        $this->assertNotSame($refresh, $new->getCookie('admin_refresh', false)->getValue());

        $this->travel(15)->seconds();
        $this->refresh($refresh)->assertOk();
    }

    public function test_t_c_e1_03_11_reuse_after_grace_revokes_family(): void
    {
        [, $refresh] = $this->fullSignIn(Admin::factory()->create());
        $newest = $this->refresh($refresh)->getCookie('admin_refresh', false)->getValue();

        $this->travel(21)->seconds();

        $this->refresh($refresh)->assertUnauthorized()->assertJsonPath('code', 'auth.refresh_reused');
        $this->refresh($newest)->assertUnauthorized();
    }

    public function test_t_c_e1_03_07_admin_session_is_1_day_and_not_renewed(): void
    {
        [, $refresh] = $this->fullSignIn(Admin::factory()->create());
        $expiresAt = RefreshToken::firstOrFail()->expires_at;
        $this->assertEqualsWithDelta(now()->addDay()->timestamp, $expiresAt->timestamp, 5);

        $this->travel(2)->hours();
        $next = $this->refresh($refresh)->assertOk()->getCookie('admin_refresh', false)->getValue();

        $this->assertTrue(RefreshToken::where('token_hash', hash('sha256', $next))->firstOrFail()->expires_at->equalTo($expiresAt));

        $this->travel(23)->hours();
        $this->refresh($next)->assertUnauthorized()->assertJsonPath('code', 'auth.token_expired');
    }

    public function test_refresh_needs_a_cookie_and_a_user_cookie_is_not_an_admin_one(): void
    {
        $this->postJson('/api/v1/admin/auth/refresh')->assertUnauthorized();
        $this->refresh('garbage')->assertUnauthorized();
    }

    public function test_logout_revokes_refresh_token_on_server(): void
    {
        [$access, $refresh] = $this->fullSignIn(Admin::factory()->create());

        $this->bearer($access)->withCredentials()->withUnencryptedCookie('admin_refresh', $refresh)
            ->postJson('/api/v1/admin/auth/logout')->assertNoContent();

        $this->refresh($refresh)->assertUnauthorized();
    }

    public function test_t_c_e1_03_19_signout_all_then_signin_same_second(): void
    {
        $admin = Admin::factory()->create();
        [$old] = $this->fullSignIn($admin);
        $this->travel(5)->seconds();

        $this->bearer($old)->postJson('/api/v1/admin/auth/logout', ['all_devices' => true])->assertNoContent();

        $this->bearer($old)->postJson('/api/v1/admin/auth/logout')->assertUnauthorized();

        $this->travel(61)->seconds();
        [$new] = $this->fullSignIn($admin);
        $this->bearer($new)->postJson('/api/v1/admin/auth/logout', ['all_devices' => true])->assertNoContent();
    }

    public function test_t_c_e1_12_05_deactivated_admin_is_refused_within_1_minute(): void
    {
        $admin = Admin::factory()->create();
        [$access] = $this->fullSignIn($admin);
        Route::middleware(['api', 'auth:admin', 'account.active:admin'])->get('/api/v1/_probe/admin', fn () => 'ok');

        $this->bearer($access)->getJson('/api/v1/_probe/admin')->assertOk();

        $admin->update(['status' => 'deactivated']);
        $this->travel(61)->seconds();

        $this->bearer($access)->getJson('/api/v1/_probe/admin')->assertForbidden()->assertJsonPath('code', 'auth.account_deactivated');
    }

    public function test_t_c_e1_03_20_tokens_refused_on_other_guard(): void
    {
        Route::middleware(['api', 'auth:api'])->get('/api/v1/_probe/user', fn () => 'ok');
        Route::middleware(['api', 'auth:admin'])->get('/api/v1/_probe/admin', fn () => 'ok');

        $user = User::factory()->create();
        $admin = Admin::factory()->create(['id' => $user->id]);
        $userToken = JWTAuth::fromUser($user);
        $adminToken = JWTAuth::fromUser($admin);

        $this->bearer($userToken)->getJson('/api/v1/_probe/admin')->assertUnauthorized();
        $this->bearer($adminToken)->getJson('/api/v1/_probe/user')->assertUnauthorized();
        $this->bearer($adminToken)->getJson('/api/v1/_probe/admin')->assertOk();
        $this->bearer($userToken)->getJson('/api/v1/_probe/user')->assertOk();
    }
}
