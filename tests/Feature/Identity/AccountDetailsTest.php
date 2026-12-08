<?php

namespace Tests\Feature\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Enums\VerificationPurpose;
use Modules\Identity\Mail\AccountNoticeMail;
use Modules\Identity\Mail\PasswordChangedMail;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Models\OneTimePassword;
use Modules\Identity\Models\User;
use Modules\Locations\Models\Location;
use Modules\Locations\Services\LocationTree;
use Tests\TestCase;

class AccountDetailsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'kT7#vq91zLm';

    private const NEW_PASSWORD = 'nW4$pz82xQr';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function user(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['email' => 'sara@example.com', 'mobile' => '+201012345678', 'password' => self::PASSWORD, 'status' => UserStatus::Active]);
    }

    /** The app instance is shared by all requests of a test; production gets fresh guards per request. */
    private function bearer(string $token): static
    {
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return $this->withToken($token);
    }

    /**
     * @return array{0: string, 1: string} access token and refresh cookie value
     */
    private function signIn(User $user): array
    {
        $response = $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => self::PASSWORD])->assertOk();

        return [$response->json('data.access_token'), $response->getCookie('refresh', false)->getValue()];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function asUser(string $method, string $uri, string $access, array $data = [], ?string $refresh = null): TestResponse
    {
        $request = $this->bearer($access);

        if ($refresh !== null) {
            $request = $request->withCredentials()->withUnencryptedCookie('refresh', $refresh);
        }

        return $request->json($method, $uri, $data);
    }

    private function emailedCode(): string
    {
        return Mail::queued(VerificationCodeMail::class)->last()->code;
    }

    public function test_t_c_e1_10_01_password_change_needs_current_and_revokes_other_sessions(): void
    {
        $user = $this->user();
        [$access, $refresh] = $this->signIn($user);
        [, $otherRefresh] = $this->signIn($user);

        $this->asUser('PUT', '/api/v1/me/password', $access, ['current_password' => 'wrong-password', 'password' => self::NEW_PASSWORD], $refresh)
            ->assertStatus(422)->assertJsonPath('code', 'auth.current_password_wrong');
        $this->assertTrue(password_verify(self::PASSWORD, $user->refresh()->password));

        $this->asUser('PUT', '/api/v1/me/password', $access, ['current_password' => self::PASSWORD, 'password' => self::NEW_PASSWORD], $refresh)
            ->assertNoContent();

        $this->assertTrue(password_verify(self::NEW_PASSWORD, $user->refresh()->password));
        $this->withCredentials()->withUnencryptedCookie('refresh', $otherRefresh)->postJson('/api/v1/auth/refresh')->assertStatus(401);
        $this->withCredentials()->withUnencryptedCookie('refresh', $refresh)->postJson('/api/v1/auth/refresh')->assertOk();
    }

    public function test_t_c_e1_10_02_password_change_sends_notice(): void
    {
        $user = $this->user();
        [$access, $refresh] = $this->signIn($user);

        $this->asUser('PUT', '/api/v1/me/password', $access, ['current_password' => self::PASSWORD, 'password' => self::NEW_PASSWORD], $refresh)->assertNoContent();

        Mail::assertQueued(PasswordChangedMail::class, fn ($mail) => $mail->hasTo('sara@example.com'));
    }

    public function test_t_c_e1_10_03_email_change_applies_only_after_valid_code(): void
    {
        $user = $this->user();
        [$access] = $this->signIn($user);

        $this->asUser('POST', '/api/v1/me/email/request', $access, ['email' => ' New@Example.com '])->assertNoContent();

        Mail::assertQueued(VerificationCodeMail::class, fn ($mail) => $mail->hasTo('new@example.com'));
        $this->assertSame('sara@example.com', $user->refresh()->email);

        $this->asUser('POST', '/api/v1/me/email/confirm', $access, ['code' => $this->emailedCode()])
            ->assertOk()->assertJsonPath('data.email', 'new@example.com');
        $this->assertSame('new@example.com', $user->refresh()->email);
        $this->assertNull(OneTimePassword::where('purpose', VerificationPurpose::EmailChange)->first());
    }

    public function test_t_c_e1_10_04_wrong_and_expired_email_change_codes(): void
    {
        $user = $this->user();
        [$access] = $this->signIn($user);

        $this->asUser('POST', '/api/v1/me/email/confirm', $access, ['code' => '123456'])->assertStatus(422)->assertJsonPath('code', 'auth.code_invalid');

        $this->asUser('POST', '/api/v1/me/email/request', $access, ['email' => 'new@example.com'])->assertNoContent();
        $wrong = $this->emailedCode() === '000000' ? '111111' : '000000';

        $this->asUser('POST', '/api/v1/me/email/confirm', $access, ['code' => $wrong])->assertStatus(422)->assertJsonPath('code', 'auth.code_invalid');
        $this->asUser('POST', '/api/v1/me/email/confirm', $access, ['code' => $wrong])->assertStatus(422)->assertJsonPath('code', 'auth.code_invalid');
        $this->asUser('POST', '/api/v1/me/email/confirm', $access, ['code' => $wrong])->assertStatus(422)->assertJsonPath('code', 'auth.code_burned');
        $this->assertSame('sara@example.com', $user->refresh()->email);

        $this->travel(2)->hours();
        [$access] = $this->signIn($user);
        $this->asUser('POST', '/api/v1/me/email/request', $access, ['email' => 'other@example.com'])->assertNoContent();
        $this->travel(11)->minutes();
        $this->asUser('POST', '/api/v1/me/email/confirm', $access, ['code' => $this->emailedCode()])->assertStatus(422)->assertJsonPath('code', 'auth.code_expired');
        $this->assertSame('sara@example.com', $user->refresh()->email);
    }

    public function test_t_c_e1_10_05_new_email_already_taken_is_refused(): void
    {
        $this->user(['email' => 'taken@example.com', 'mobile' => '+201112345678']);
        $user = $this->user();
        [$access] = $this->signIn($user);

        $this->asUser('POST', '/api/v1/me/email/request', $access, ['email' => 'Taken@Example.com'])
            ->assertStatus(422)->assertJsonPath('code', 'identity.email_taken');

        Mail::assertNotQueued(VerificationCodeMail::class);
    }

    public function test_t_c_e1_10_06_old_email_gets_notice(): void
    {
        $user = $this->user();
        [$access] = $this->signIn($user);

        $this->asUser('POST', '/api/v1/me/email/request', $access, ['email' => 'new@example.com'])->assertNoContent();
        Mail::assertNotQueued(AccountNoticeMail::class);

        $this->asUser('POST', '/api/v1/me/email/confirm', $access, ['code' => $this->emailedCode()])->assertOk();

        Mail::assertQueued(AccountNoticeMail::class, fn ($mail) => $mail->hasTo('sara@example.com') && $mail->notice === 'email_changed');
    }

    public function test_t_c_e1_10_07_mobile_change_follows_e1_01_rules(): void
    {
        $this->user(['email' => 'other@example.com', 'mobile' => '+201112345678']);
        $user = $this->user();
        [$access] = $this->signIn($user);

        $this->asUser('PUT', '/api/v1/me/mobile', $access, ['mobile' => '01512345678'])
            ->assertOk()->assertJsonPath('data.mobile', '+201512345678');
        $this->asUser('PUT', '/api/v1/me/mobile', $access, ['mobile' => '+20 122 345 6789'])->assertOk()->assertJsonPath('data.mobile', '+201223456789');
        $this->asUser('PUT', '/api/v1/me/mobile', $access, ['mobile' => '0661234567'])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->asUser('PUT', '/api/v1/me/mobile', $access, ['mobile' => '٠١٠١٢٣٤٥٦٧٨'])->assertStatus(422)->assertJsonPath('code', 'identity.arabic_digits_not_allowed');
        $this->asUser('PUT', '/api/v1/me/mobile', $access, ['mobile' => '01112345678'])->assertStatus(422)->assertJsonPath('code', 'identity.mobile_taken');
        $this->assertSame('+201223456789', $user->refresh()->mobile);
    }

    public function test_t_c_e1_10_08_adding_number_after_release_ends_number_missing(): void
    {
        $user = $this->user(['mobile' => null]);
        [$access] = $this->signIn($user);

        $this->asUser('PUT', '/api/v1/me/mobile', $access, ['mobile' => '01012345678'])
            ->assertOk()->assertJsonPath('data.mobile', '+201012345678')->assertJsonPath('data.mobile_missing', false);
        $this->assertSame('+201012345678', $user->refresh()->mobile);
    }

    public function test_t_c_e1_10_09_language_preference_is_saved(): void
    {
        $user = $this->user();
        [$access] = $this->signIn($user);

        $this->asUser('PATCH', '/api/v1/me/language', $access, ['locale' => 'en'])->assertOk()->assertJsonPath('data.locale', 'en');
        $this->assertSame('en', $user->refresh()->locale);
        $this->asUser('PATCH', '/api/v1/me/language', $access, ['locale' => 'fr'])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->flushHeaders()->postJson('/api/v1/me/email/confirm', ['code' => '123456'])->assertStatus(401);
    }

    public function test_t_c_e2_07_05_user_sets_and_clears_their_area(): void
    {
        app(LocationTree::class)->forget();
        $cairo = Location::factory()->create(['name' => ['ar' => 'القاهرة', 'en' => 'Cairo']]);
        $area = Location::factory()->areaOf($cairo)->create(['name' => ['ar' => 'مدينة نصر', 'en' => null]]);
        $user = $this->user();
        [$access] = $this->signIn($user);

        $this->withHeader('Accept-Language', 'ar')->asUser('PUT', '/api/v1/me/area', $access, ['area_id' => $area->id])
            ->assertOk()
            ->assertJsonPath('data.area', ['id' => $area->id, 'name' => 'مدينة نصر', 'governorate' => ['id' => $cairo->id, 'name' => 'القاهرة']]);
        $this->assertSame($area->id, $user->refresh()->area_id);

        $this->bearer($access)->withHeader('Accept-Language', 'en')->putJson('/api/v1/me/area', ['area_id' => $area->id])
            ->assertOk()->assertJsonPath('data.area.name', 'مدينة نصر')->assertJsonPath('data.area.governorate.name', 'Cairo');

        $this->asUser('PUT', '/api/v1/me/area', $access, ['area_id' => null])->assertOk()->assertJsonPath('data.area', null);
        $this->assertNull($user->refresh()->area_id);
        $this->asUser('PUT', '/api/v1/me/area', $access, [])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
    }

    public function test_t_c_e2_07_06_account_area_must_be_a_visible_area(): void
    {
        app(LocationTree::class)->forget();
        $cairo = Location::factory()->create();
        $area = Location::factory()->areaOf($cairo)->create();
        $hiddenArea = Location::factory()->areaOf($cairo)->hidden()->create();
        $hiddenGovernorate = Location::factory()->hidden()->create();
        $areaUnderHidden = Location::factory()->areaOf($hiddenGovernorate)->create();
        $user = $this->user();
        [$access] = $this->signIn($user);

        foreach ([$cairo->id, $hiddenArea->id, $areaUnderHidden->id, 999999] as $refused) {
            $this->asUser('PUT', '/api/v1/me/area', $access, ['area_id' => $refused])->assertStatus(422)->assertJsonPath('code', 'locations.must_be_area');
        }
        $this->assertNull($user->refresh()->area_id);

        $this->asUser('PUT', '/api/v1/me/area', $access, ['area_id' => $area->id])->assertOk();
        $this->asUser('PUT', '/api/v1/me/area', $access, ['area_id' => $hiddenArea->id])->assertStatus(422);
        $this->assertSame($area->id, $user->refresh()->area_id);

        $area->forceFill(['hidden_at' => now()])->save();
        app(LocationTree::class)->forget();
        $this->asUser('PUT', '/api/v1/me/area', $access, ['area_id' => $area->id])->assertOk()->assertJsonPath('data.area.id', $area->id);
        $this->assertSame($area->id, $user->refresh()->area_id);
    }
}
