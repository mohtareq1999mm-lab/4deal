<?php

namespace Tests\Integration\Identity;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Modules\Identity\Models\User;
use Modules\Settings\Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Not wrapped in a test transaction: the rival request must really commit on its own connection.
 */
class ConcurrentRegistrationTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function races(): array
    {
        return [
            'same email' => ['sara@example.com', '+201111111111', 'identity.email_taken'],
            'same mobile' => ['other@example.com', '+201012345678', 'identity.mobile_taken'],
        ];
    }

    #[DataProvider('races')]
    public function test_t_c_e1_01_21_concurrent_duplicate_registration_is_clean_error(string $rivalEmail, string $rivalMobile, string $expectedCode): void
    {
        Cache::store('failover')->forget(Settings::CACHE_KEY);
        Mail::fake();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response(''), '*' => Http::response(['success' => true])]);
        config(['database.connections.rival' => config('database.connections.'.config('database.default'))]);

        // The rival request commits between our checks and our insert.
        $raced = false;
        User::creating(function () use (&$raced, $rivalEmail, $rivalMobile): void {
            if ($raced) {
                return;
            }
            $raced = true;
            DB::connection('rival')->table('users')->insert([
                'email' => $rivalEmail, 'mobile' => $rivalMobile, 'password' => 'x',
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->postJson('/api/v1/auth/register', [
            'email' => 'sara@example.com', 'mobile' => '01012345678', 'password' => 'kT7#vq91zLm',
            'accepted_terms' => true, 'captcha_token' => 'token',
        ])->assertStatus(422)->assertJsonPath('code', $expectedCode);

        $this->assertSame(1, User::count());
    }
}
