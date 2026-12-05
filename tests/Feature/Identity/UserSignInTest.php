<?php

namespace Tests\Feature\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Identity\Actions\RevokeTokens;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\RefreshToken;
use Modules\Identity\Models\User;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class UserSignInTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'kT7#vq91zLm';

    /** The app instance is shared by all requests of a test; production gets fresh guards per request. */
    private function bearer(string $token): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken($token);
    }

    private function user(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['mobile' => '+201012345678', 'password' => self::PASSWORD, 'status' => UserStatus::Active]);
    }

    private function login(string $login, string $password = self::PASSWORD): TestResponse
    {
        return $this->postJson('/api/v1/auth/login', ['login' => $login, 'password' => $password]);
    }

    private function refresh(string $refreshToken): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('refresh', $refreshToken)->postJson('/api/v1/auth/refresh');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function logout(string $access, array $data = [], ?string $refresh = null): TestResponse
    {
        $request = $this->bearer($access);

        if ($refresh !== null) {
            $request = $request->withCredentials()->withUnencryptedCookie('refresh', $refresh);
        }

        return $request->postJson('/api/v1/auth/logout', $data);
    }

    /**
     * @return array{0: string, 1: string} access token and refresh cookie value
     */
    private function signIn(User $user): array
    {
        $response = $this->login($user->email)->assertOk();

        return [$response->json('data.access_token'), $response->getCookie('refresh', false)->getValue()];
    }

    public function test_t_c_e1_03_01_sign_in_by_mobile_and_by_email(): void
    {
        $user = $this->user(['email' => 'sara@example.com']);

        foreach (['SARA@example.com', '01012345678', '+20 101 234 5678'] as $login) {
            $response = $this->login($login)->assertOk();
            $this->assertNotEmpty($response->json('data.access_token'));
            $this->assertSame(900, $response->json('data.expires_in'));
            $this->assertSame('/api/v1/auth', $response->getCookie('refresh', false)->getPath());
            $this->assertTrue($response->getCookie('refresh', false)->isHttpOnly());
            $this->assertTrue($response->getCookie('refresh', false)->isSecure());
        }

        $this->assertSame(3, RefreshToken::where('subject_id', $user->id)->count());
    }

    public function test_t_c_e1_03_02_sign_out_revokes_refresh_token_on_server(): void
    {
        [$access, $refresh] = $this->signIn($this->user());

        $this->logout($access, [], $refresh)->assertNoContent();

        $this->assertNotNull(RefreshToken::firstOrFail()->revoked_at);
        $this->refresh($refresh)->assertUnauthorized();
    }

    public function test_t_c_e1_03_03_five_wrong_passwords_lock_user_for_15_minutes(): void
    {
        $user = $this->user();

        foreach (range(1, 5) as $ignored) {
            $this->login($user->email, 'wrong')->assertUnauthorized()->assertJsonPath('code', 'auth.invalid_credentials');
        }

        $locked = $this->login($user->email)->assertStatus(429)->assertJsonPath('code', 'auth.too_many_attempts');
        $this->assertGreaterThan(0, $locked->json('meta.retry_after'));
        $this->assertLessThanOrEqual(900, $locked->json('meta.retry_after'));

        $this->travel(16)->minutes();

        $this->login($user->email)->assertOk();
    }

    public function test_t_c_e1_03_05_separate_ip_limit(): void
    {
        config(['identity.sign_in.ip_max_wrong_passwords' => 2]);

        foreach (range(1, 2) as $i) {
            $this->login("nobody$i@example.com", 'x')->assertUnauthorized();
        }

        $this->login($this->user()->email)->assertStatus(429);
    }

    public function test_unknown_account_and_wrong_password_get_the_same_error(): void
    {
        $user = $this->user();

        $wrong = $this->login($user->email, 'nope')->assertUnauthorized()->json();
        $unknown = $this->login('ghost@example.com', 'nope')->assertUnauthorized()->json();
        $badMobile = $this->login('0999', 'nope')->assertUnauthorized()->json();

        unset($wrong['request_id'], $unknown['request_id'], $badMobile['request_id']);
        $this->assertSame($wrong, $unknown);
        $this->assertSame($wrong, $badMobile);
    }

    public function test_t_c_e1_03_06_suspended_message_only_after_correct_password(): void
    {
        $user = $this->user(['status' => UserStatus::Suspended]);

        $this->login($user->email, 'wrong')->assertUnauthorized()->assertJsonPath('code', 'auth.invalid_credentials');
        $this->login($user->email)->assertForbidden()->assertJsonPath('code', 'auth.account_suspended');
        $this->assertSame(0, RefreshToken::count());
    }

    public function test_pending_account_cannot_sign_in(): void
    {
        $user = User::factory()->pending()->create(['mobile' => '+201012345678', 'password' => self::PASSWORD]);

        $this->login($user->email)->assertUnauthorized()->assertJsonPath('code', 'auth.invalid_credentials');
    }

    public function test_t_c_e1_03_07_user_session_30_days_and_renewed_on_refresh(): void
    {
        [, $refresh] = $this->signIn($this->user());
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, RefreshToken::firstOrFail()->expires_at->timestamp, 5);

        $this->travel(10)->days();
        $response = $this->refresh($refresh)->assertOk();

        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, RefreshToken::latest('id')->firstOrFail()->expires_at->timestamp, 5);
        $this->assertNotSame($refresh, $response->getCookie('refresh', false)->getValue());
    }

    public function test_t_c_e1_03_08_suspended_user_refused_and_refresh_revoked(): void
    {
        $user = $this->user();
        [$access, $refresh] = $this->signIn($user);

        $user->forceFill(['status' => UserStatus::Suspended])->save();
        app(RevokeTokens::class)->forAccount($user);

        $this->logout($access)->assertForbidden()->assertJsonPath('code', 'auth.account_suspended');
        $this->refresh($refresh)->assertUnauthorized();
    }

    public function test_refresh_grace_and_reuse_follow_the_admin_rules(): void
    {
        [, $first] = $this->signIn($this->user());

        $second = $this->refresh($first)->assertOk()->getCookie('refresh', false)->getValue();
        $this->travel(10)->seconds();
        $this->refresh($first)->assertOk();

        $this->travel(30)->seconds();
        $this->refresh($first)->assertUnauthorized()->assertJsonPath('code', 'auth.refresh_reused');
        $this->refresh($second)->assertUnauthorized();
    }

    public function test_sign_out_all_devices_ends_every_session(): void
    {
        $user = $this->user();
        [$access] = $this->signIn($user);
        [, $otherRefresh] = $this->signIn($user);

        $this->logout($access, ['all_devices' => true])->assertNoContent();

        $this->refresh($otherRefresh)->assertUnauthorized();
        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());
    }

    public function test_t_c_e1_03_01_sign_out_with_expired_access_token_still_ends_the_session(): void
    {
        [$access, $refresh] = $this->signIn($this->user());
        $this->travel(2)->hours();

        $this->logout($access, refresh: $refresh)->assertNoContent();

        $this->refresh($refresh)->assertUnauthorized();
        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());
    }

    public function test_t_c_e1_03_19_signout_all_then_signin_same_second(): void
    {
        $user = $this->user();
        [$access] = $this->signIn($user);

        $this->logout($access, ['all_devices' => true])->assertNoContent();
        [$newAccess] = $this->signIn($user);

        $this->logout($newAccess)->assertNoContent();
    }

    public function test_t_c_e1_03_20_tokens_refused_on_other_guard(): void
    {
        $user = $this->user();
        $admin = Admin::factory()->create();
        [$userAccess] = $this->signIn($user);
        $adminAccess = JWTAuth::fromUser($admin);

        $this->bearer($userAccess)->postJson('/api/v1/admin/auth/logout')->assertUnauthorized();
        $this->logout($adminAccess)->assertUnauthorized();
    }

    public function test_t_c_e1_03_22_google_only_message(): void
    {
        $user = $this->user(['password' => null]);

        $this->login($user->email)->assertUnauthorized()->assertJsonPath('code', 'auth.google_only_account');
        $this->login('01012345678', 'whatever')->assertUnauthorized()->assertJsonPath('code', 'auth.google_only_account');
    }
}
