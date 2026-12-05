<?php

namespace Tests\Acceptance\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Modules\Identity\Mail\VerificationCodeMail;
use Modules\Identity\Models\RefreshToken;
use Modules\Identity\Models\User;
use Modules\Settings\Database\Seeders\LegalDocumentSeeder;
use Modules\Settings\Settings;
use Tests\TestCase;

class RegisterAndSignInTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e1_01_16_correct_code_activates_and_signs_in(): void
    {
        Cache::store('failover')->forget(Settings::CACHE_KEY);
        Mail::fake();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response(''), '*' => Http::response(['success' => true])]);
        $this->seed(LegalDocumentSeeder::class);

        $this->postJson('/api/v1/auth/register', [
            'email' => 'sara@example.com', 'mobile' => '01012345678', 'password' => 'kT7#vq91zLm',
            'accepted_terms' => true, 'captcha_token' => 'token',
        ])->assertCreated();
        $this->assertSame('pending', User::first()->status->value);

        $code = Mail::queued(VerificationCodeMail::class)->last()->code;
        $response = $this->postJson('/api/v1/auth/verify-email', ['email' => 'sara@example.com', 'code' => $code])->assertOk();

        $user = User::first();
        $this->assertSame('active', $user->status->value);
        $this->assertNotNull($user->activated_at);
        $this->assertNull($user->pending_expires_at);
        $this->assertNotEmpty($response->json('data.access_token'));
        $refresh = $response->getCookie('refresh', false);
        $this->assertTrue($refresh->isHttpOnly());
        $this->assertSame('/api/v1/auth', $refresh->getPath());
        $this->assertSame(1, RefreshToken::where('subject_id', $user->id)->count());
    }
}
