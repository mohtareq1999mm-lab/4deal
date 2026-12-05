<?php

namespace Tests\Integration\Identity;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Settings\Database\Seeders\LegalDocumentSeeder;
use Modules\Settings\Settings;
use Tests\Support\FakesGoogle;
use Tests\TestCase;

/**
 * Not wrapped in a test transaction: the rival request must really commit on its own connection.
 */
class ConcurrentGoogleSignInTest extends TestCase
{
    use DatabaseMigrations, FakesGoogle;

    public function test_t_c_e1_02_concurrent_first_google_sign_in_signs_in_instead_of_failing(): void
    {
        Cache::store('failover')->forget(Settings::CACHE_KEY);
        $this->fakeGoogleKeys();
        $this->seed(LegalDocumentSeeder::class);
        config(['database.connections.rival' => config('database.connections.'.config('database.default'))]);

        $raced = false;
        User::creating(function () use (&$raced): void {
            if ($raced) {
                return;
            }
            $raced = true;
            DB::connection('rival')->table('users')->insert([
                'email' => 'sara@example.com', 'google_sub' => '1100000000000000001', 'password' => 'x',
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->postJson('/api/v1/auth/google', ['id_token' => $this->googleIdToken(), 'accepted_terms' => true])
            ->assertOk()->assertJsonStructure(['data' => ['access_token']]);

        $this->assertSame(1, User::count());
    }
}
