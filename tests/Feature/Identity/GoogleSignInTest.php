<?php

namespace Tests\Feature\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Modules\Admin\Models\Admin;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Models\RefreshToken;
use Modules\Identity\Models\User;
use Modules\Settings\Database\Seeders\LegalDocumentSeeder;
use Modules\Settings\Models\LegalAcceptance;
use Modules\Settings\Settings;
use Tests\Support\FakesGoogle;
use Tests\TestCase;

class GoogleSignInTest extends TestCase
{
    use FakesGoogle, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeGoogleKeys();
        $this->seed(LegalDocumentSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function google(array $claims = [], bool $accepted = true): TestResponse
    {
        return $this->postJson('/api/v1/auth/google', ['id_token' => $this->googleIdToken($claims), 'accepted_terms' => $accepted]);
    }

    public function test_t_c_e1_02_02_google_signup_stores_acceptance(): void
    {
        $this->google()->assertOk();

        $user = User::firstOrFail();
        $this->assertSame(2, LegalAcceptance::where('user_id', $user->id)->count());
        $this->assertNotNull(LegalAcceptance::first()->accepted_at);
    }

    public function test_t_c_e1_02_02_new_google_user_must_accept_terms(): void
    {
        $this->google(accepted: false)->assertUnprocessable()->assertJsonValidationErrorFor('accepted_terms');

        $this->assertSame(0, User::count());
    }

    public function test_t_c_e1_02_03_user_is_identified_by_google_sub_not_email(): void
    {
        $this->google()->assertOk();
        $user = User::firstOrFail();

        $this->google(['email' => 'new-address@example.com'], accepted: false)->assertOk();

        $this->assertSame(1, User::count());
        $this->assertSame($user->id, User::firstOrFail()->id);
        $this->assertSame('1100000000000000001', $user->google_sub);
    }

    public function test_t_c_e1_02_04_existing_verified_email_is_linked(): void
    {
        $existing = User::factory()->create(['email' => 'sara@example.com', 'mobile' => '+201012345678']);

        $this->google(accepted: false)->assertOk();

        $this->assertSame(1, User::count());
        $this->assertSame('1100000000000000001', $existing->refresh()->google_sub);
        $this->assertTrue(Hash::check('password', $existing->password));
    }

    public function test_t_c_e1_02_05_pending_account_is_activated_and_password_discarded(): void
    {
        $pending = User::factory()->pending()->create(['email' => 'sara@example.com', 'mobile' => '+201012345678']);
        RefreshToken::create([
            'family_id' => 'f', 'subject_type' => $pending->getMorphClass(), 'subject_id' => $pending->id,
            'token_hash' => 'h', 'expires_at' => now()->addDay(),
        ]);

        $this->google()->assertOk();

        $pending->refresh();
        $this->assertSame('active', $pending->status->value);
        $this->assertNull($pending->password);
        $this->assertNull($pending->pending_expires_at);
        $this->assertNotNull($pending->activated_at);
        $this->assertNotNull($pending->tokens_valid_after);
        $this->assertSame(1, RefreshToken::where('subject_id', $pending->id)->whereNotNull('revoked_at')->count());
        $this->assertSame(2, LegalAcceptance::where('user_id', $pending->id)->count());
    }

    public function test_t_c_e1_02_07_google_only_account_sees_specific_message(): void
    {
        $this->google()->assertOk();

        $this->postJson('/api/v1/auth/login', ['login' => 'sara@example.com', 'password' => 'kT7#vq91zLm'])
            ->assertUnauthorized()->assertJsonPath('code', 'auth.google_only_account');
    }

    public function test_t_c_e1_02_08_forgot_password_works_for_google_only_account(): void
    {
        Mail::fake();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response(''), '*' => Http::response(['success' => true])]);
        $this->google()->assertOk();
        $password = 'Zx4$wn82pQr';

        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'sara@example.com', 'captcha_token' => 'ok'])->assertNoContent();
        $code = Mail::queued(VerificationCodeMail::class)->last()->code;
        $this->postJson('/api/v1/auth/password/reset', ['email' => 'sara@example.com', 'code' => $code, 'password' => $password])->assertNoContent();

        $this->postJson('/api/v1/auth/login', ['login' => 'sara@example.com', 'password' => $password])->assertOk();
        $this->assertSame('1100000000000000001', User::firstOrFail()->google_sub);
    }

    public function test_t_c_e1_02_10_admin_cannot_sign_in_with_google(): void
    {
        Admin::factory()->create(['email' => 'sara@example.com']);

        $this->google()->assertForbidden();

        $this->assertSame(0, User::count());
    }

    public function test_t_c_e1_02_11_google_refused_when_switch_off(): void
    {
        app(Settings::class)->set('google_sign_in_enabled', false);

        $this->google()->assertForbidden()->assertJsonPath('code', 'auth.google_disabled');
    }

    public function test_t_c_e1_02_13_bad_audience_or_expired_token_refused(): void
    {
        $this->google(['aud' => 'someone-else'])->assertUnauthorized()->assertJsonPath('code', 'auth.google_token_invalid');
        $this->google(['exp' => time() - 60])->assertUnauthorized()->assertJsonPath('code', 'auth.google_token_invalid');
        $this->google(['iss' => 'https://evil.example.com'])->assertUnauthorized()->assertJsonPath('code', 'auth.google_token_invalid');
        $this->postJson('/api/v1/auth/google', ['id_token' => 'garbage', 'accepted_terms' => true])->assertUnauthorized();
        $this->google(['email_verified' => false])->assertUnprocessable()->assertJsonPath('code', 'auth.google_email_unverified');

        $this->assertSame(0, User::count());
    }

    public function test_t_c_e1_02_14_suspended_user_refused(): void
    {
        $this->google()->assertOk();
        User::query()->update(['status' => 'suspended']);

        $this->google()->assertForbidden()->assertJsonPath('code', 'auth.account_suspended');
    }
}
