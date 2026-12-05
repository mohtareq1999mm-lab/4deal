<?php

namespace Tests\Acceptance\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Models\RefreshToken;
use Modules\Identity\Models\User;
use Modules\Settings\Database\Seeders\LegalDocumentSeeder;
use Tests\Support\FakesGoogle;
use Tests\TestCase;

class GoogleSignInTest extends TestCase
{
    use FakesGoogle, RefreshDatabase;

    public function test_t_c_e1_02_01_new_google_user_is_created_and_signed_in(): void
    {
        $this->fakeGoogleKeys();
        $this->seed(LegalDocumentSeeder::class);

        $response = $this->postJson('/api/v1/auth/google', ['id_token' => $this->googleIdToken(), 'accepted_terms' => true])->assertOk();

        $user = User::firstOrFail();
        $this->assertSame('active', $user->status->value);
        $this->assertNull($user->mobile);
        $this->assertNull($user->password);
        $this->assertNotEmpty($response->json('data.access_token'));
        $this->assertTrue($response->getCookie('refresh', false)->isHttpOnly());
        $this->assertSame(1, RefreshToken::where('subject_id', $user->id)->count());
    }
}
