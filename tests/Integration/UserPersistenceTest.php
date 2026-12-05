<?php

namespace Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Models\User;
use Tests\TestCase;

class UserPersistenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_factory_record_is_stored_and_found_in_the_database(): void
    {
        $user = User::factory()->create(['email' => 'integration@example.com']);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'integration@example.com']);
        $this->assertTrue(User::whereEmail('integration@example.com')->first()->is($user));
    }
}
