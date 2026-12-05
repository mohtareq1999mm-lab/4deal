<?php

namespace Tests\Feature\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Models\User;
use Modules\Identity\Models\VerificationCode;
use Modules\Settings\Database\Seeders\LegalDocumentSeeder;
use Modules\Settings\Models\LegalAcceptance;
use Modules\Settings\Settings;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'kT7#vq91zLm';

    private bool $captchaPasses = true;

    private string $pwnedBody = '';

    private int $pwnedStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::store('failover')->forget(Settings::CACHE_KEY);
        Mail::fake();
        Http::fake([
            'api.pwnedpasswords.com/*' => fn () => Http::response($this->pwnedBody, $this->pwnedStatus),
            '*' => fn () => Http::response(['success' => $this->captchaPasses]),
        ]);
        $this->seed(LegalDocumentSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function register(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/auth/register', $overrides + [
            'email' => 'Sara@Example.com',
            'mobile' => '01012345678',
            'password' => self::PASSWORD,
            'accepted_terms' => true,
            'captcha_token' => 'turnstile-token',
        ]);
    }

    private function emailedCode(): string
    {
        return Mail::queued(VerificationCodeMail::class)->last()->code;
    }

    private function verify(string $email, string $code): TestResponse
    {
        return $this->postJson('/api/v1/auth/verify-email', ['email' => $email, 'code' => $code]);
    }

    private function wrongCode(): string
    {
        return $this->emailedCode() === '000000' ? '111111' : '000000';
    }

    private function resend(): TestResponse
    {
        return $this->postJson('/api/v1/auth/resend-code', ['email' => 'sara@example.com', 'purpose' => 'registration']);
    }

    public function test_t_c_e1_01_01_registration_requires_terms_acceptance(): void
    {
        $this->register(['accepted_terms' => false])->assertStatus(422)->assertJsonPath('code', 'validation.failed')
            ->assertJsonValidationErrors('accepted_terms', 'errors');
        $this->register(['accepted_terms' => null])->assertStatus(422);

        $this->register()->assertCreated()->assertJsonPath('data', ['status' => 'pending', 'email' => 'sara@example.com']);
        Mail::assertQueued(VerificationCodeMail::class, fn ($mail) => $mail->hasTo('sara@example.com'));
    }

    public function test_t_c_e1_01_02_email_is_trimmed_lowercased_and_unique(): void
    {
        $this->register(['email' => '  Sara+Ads@Example.COM '])->assertCreated();
        $this->assertDatabaseHas('users', ['email' => 'sara+ads@example.com', 'status' => 'pending']);

        User::factory()->create(['email' => 'taken@example.com', 'mobile' => '+201111111111']);
        $this->register(['email' => ' TAKEN@example.com', 'mobile' => '01222222222'])
            ->assertStatus(422)->assertJsonPath('code', 'identity.email_taken');
    }

    public function test_t_c_e1_01_04_arabic_digits_are_refused_with_message(): void
    {
        $response = $this->register(['mobile' => '٠١٠١٢٣٤٥٦٧٨'])->assertStatus(422);

        $response->assertJsonPath('code', 'identity.arabic_digits_not_allowed');
        $this->assertStringContainsString('0-9', $response->json('errors.mobile.0'));
        $this->assertDatabaseCount('users', 0);
    }

    public function test_t_c_e1_01_05_duplicate_mobile_is_refused(): void
    {
        User::factory()->create(['mobile' => '+201012345678']);

        $this->register(['mobile' => '+20 1012345678'])->assertStatus(422)->assertJsonPath('code', 'identity.mobile_taken');
        $this->register(['mobile' => '1312345678'])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
    }

    public function test_t_c_e1_01_06_password_rules_and_common_passwords(): void
    {
        $this->register(['password' => 'short1'])->assertStatus(422)->assertJsonValidationErrors('password', 'errors');
        $this->register(['password' => '01012345678'])->assertStatus(422)->assertJsonValidationErrors('password', 'errors');
        $this->register(['password' => '+201012345678'])->assertStatus(422)->assertJsonValidationErrors('password', 'errors');
        $this->register(['password' => 'Password'])->assertStatus(422)->assertJsonValidationErrors('password', 'errors');
        $this->register(['password' => 'iloveyou'])->assertStatus(422)->assertJsonValidationErrors('password', 'errors');

        $this->register(['password' => 'any chars ok ✓ 12'])->assertCreated();
    }

    public function test_t_c_e1_01_06b_breached_password_is_refused_and_outage_fails_open(): void
    {
        $this->pwnedBody = substr(strtoupper(sha1(self::PASSWORD)), 5).':12';
        $this->register()->assertStatus(422)->assertJsonValidationErrors('password', 'errors');

        $this->pwnedBody = 'boom';
        $this->pwnedStatus = 500;
        $this->register()->assertCreated();
    }

    public function test_t_c_e1_01_07_captcha_failure_is_refused(): void
    {
        $this->captchaPasses = false;

        $this->register()->assertStatus(422)->assertJsonPath('code', 'auth.captcha_failed');
        $this->register(['captcha_token' => null])->assertStatus(422);
        $this->assertDatabaseCount('users', 0);
        Mail::assertNothingQueued();
    }

    public function test_t_c_e1_01_08_ip_limit_of_10_code_emails_per_hour(): void
    {
        foreach (range(1, 10) as $i) {
            $this->register(['email' => "user$i@example.com", 'mobile' => '010000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)])->assertCreated();
        }

        $this->register(['email' => 'user11@example.com', 'mobile' => '01000000011'])
            ->assertStatus(429)->assertJsonPath('code', 'auth.too_many_attempts')->assertJsonStructure(['meta' => ['retry_after']]);
        $this->assertDatabaseMissing('users', ['email' => 'user11@example.com']);
    }

    public function test_t_c_e1_01_09_valid_wrong_expired_and_repeated_codes(): void
    {
        $this->register()->assertCreated();
        $code = $this->emailedCode();

        $this->verify('sara@example.com', $this->wrongCode())->assertStatus(422)->assertJsonPath('code', 'auth.code_invalid');
        $this->verify('sara@example.com', $code)->assertOk();
        $this->verify('sara@example.com', $code)->assertStatus(422)->assertJsonPath('code', 'auth.code_invalid');

        $this->register(['email' => 'late@example.com', 'mobile' => '01099999999'])->assertCreated();
        $late = $this->emailedCode();
        $this->travel(11)->minutes();
        $this->verify('late@example.com', $late)->assertStatus(422)->assertJsonPath('code', 'auth.code_expired');
        $this->assertDatabaseHas('users', ['email' => 'late@example.com', 'status' => 'pending']);
    }

    public function test_t_c_e1_01_10_code_burned_after_three_wrong_attempts(): void
    {
        $this->register()->assertCreated();
        $code = $this->emailedCode();

        $this->verify('sara@example.com', $this->wrongCode())->assertJsonPath('code', 'auth.code_invalid');
        $this->verify('sara@example.com', $this->wrongCode())->assertJsonPath('code', 'auth.code_invalid');
        $this->verify('sara@example.com', $this->wrongCode())->assertJsonPath('code', 'auth.code_burned');
        $this->verify('sara@example.com', $code)->assertStatus(422)->assertJsonPath('code', 'auth.code_burned');
        $this->assertSame(UserStatus::Pending, User::first()->status);
    }

    public function test_t_c_e1_01_11_old_code_fails_after_resend(): void
    {
        $this->register()->assertCreated();
        $old = $this->emailedCode();

        $this->travel(61)->seconds();
        $this->resend()->assertNoContent();
        $new = $this->emailedCode();

        $this->assertNotSame($old, $new);
        $this->verify('sara@example.com', $old)->assertStatus(422);
        $this->verify('sara@example.com', $new)->assertOk();
    }

    public function test_t_c_e1_01_12_resend_waits_60_seconds_and_3_per_hour(): void
    {
        $this->register()->assertCreated();

        $this->resend()->assertStatus(429)->assertJsonPath('code', 'auth.too_many_attempts')
            ->assertJsonPath('meta.retry_after', fn ($seconds) => $seconds > 0 && $seconds <= 60);

        $this->travel(61)->seconds();
        $this->resend()->assertNoContent();
        $this->travel(61)->seconds();
        $this->resend()->assertNoContent();
        $this->travel(61)->seconds();
        $this->resend()->assertStatus(429);
        Mail::assertQueuedCount(3);
    }

    public function test_t_c_e1_01_15_registering_again_updates_pending_account(): void
    {
        $this->register()->assertCreated();
        $first = User::first();

        $this->travel(61)->seconds();
        $this->register(['mobile' => '01112345678', 'password' => 'another#Pass77'])->assertCreated();

        $this->assertDatabaseCount('users', 1);
        $user = User::first();
        $this->assertSame($first->id, $user->id);
        $this->assertSame('+201112345678', $user->mobile);
        $this->assertTrue(password_verify('another#Pass77', $user->password));
        Mail::assertQueuedCount(2);

        $this->verify('sara@example.com', $this->emailedCode())->assertOk();
    }

    public function test_t_c_e1_01_17_acceptance_stores_versions_time_and_language(): void
    {
        $this->register(['locale' => 'en'])->assertCreated();
        $this->assertDatabaseCount('legal_acceptances', 0);

        $this->verify('sara@example.com', $this->emailedCode())->assertOk();

        $user = User::first();
        $this->assertSame(2, LegalAcceptance::where('user_id', $user->id)->count());
        $this->assertSame(['en'], LegalAcceptance::pluck('language')->unique()->all());
        $this->assertSame([1], LegalAcceptance::join('legal_document_versions as v', 'v.id', '=', 'legal_document_version_id')->pluck('v.number')->unique()->all());
        $this->assertNotNull(LegalAcceptance::first()->accepted_at);
    }

    protected function tearDown(): void
    {
        Cache::store('failover')->forget(Settings::CACHE_KEY);
        parent::tearDown();
    }

    public function test_t_c_e1_01_22_registration_refused_when_switch_off(): void
    {
        app(Settings::class)->set('registrations_enabled', false);

        $this->register()->assertStatus(403)->assertJsonPath('code', 'auth.registrations_disabled');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_t_c_e1_01_23_expired_pending_identity_is_freed(): void
    {
        $this->register()->assertCreated();
        $this->travel(49)->hours();

        $this->register(['email' => 'new@example.com'])->assertCreated();

        $this->assertDatabaseMissing('users', ['email' => 'sara@example.com']);
        $this->assertSame('+201012345678', User::where('email', 'new@example.com')->value('mobile'));
        $this->assertSame(1, VerificationCode::where('email', 'new@example.com')->count());
    }
}
