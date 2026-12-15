<?php

namespace Tests\Feature\Ads;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdContactEvent;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

/**
 * TC-E3-09-03 to 07: `POST /api/v1/ads/{ad}/contact` and `POST /api/v1/ads/{ad}/contact-events`.
 */
class AdContactTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(): User
    {
        $user = User::factory()->create(['status' => UserStatus::Active]);
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();
        $this->withToken(JWTAuth::fromUser($user));

        return $user;
    }

    private function liveAd(array $overrides = []): Ad
    {
        return Ad::factory()->live()->create($overrides + ['phone' => '+201001234567', 'whatsapp' => '+201111234567', 'show_phone' => true, 'show_whatsapp' => true]);
    }

    public function test_t_c_e3_09_03_contact_endpoint_needs_sign_in(): void
    {
        $ad = $this->liveAd();

        $this->postJson("/api/v1/ads/{$ad->id}/contact")->assertStatus(401)->assertJsonPath('code', 'auth.unauthenticated');
        $this->postJson("/api/v1/ads/{$ad->id}/contact-events", ['type' => 'call'])->assertStatus(401);
        $this->assertSame(0, AdContactEvent::query()->count());
    }

    public function test_signed_in_user_reveals_shown_numbers_and_the_reveal_is_recorded(): void
    {
        $ad = $this->liveAd();
        $user = $this->signIn();

        $this->postJson("/api/v1/ads/{$ad->id}-slug/contact")
            ->assertOk()
            ->assertJsonPath('data.phone', '+201001234567')
            ->assertJsonPath('data.whatsapp', '+201111234567');

        $this->assertDatabaseHas('ad_contact_events', ['ad_id' => $ad->id, 'user_id' => $user->id, 'type' => 'reveal']);
    }

    public function test_t_c_e3_09_04_hidden_numbers_are_never_returned(): void
    {
        $ad = $this->liveAd(['show_whatsapp' => false]);
        $this->signIn();

        $response = $this->postJson("/api/v1/ads/{$ad->id}/contact")
            ->assertOk()
            ->assertJsonPath('data.phone', '+201001234567')
            ->assertJsonPath('data.whatsapp', null);

        $this->assertStringNotContainsString('1111234567', $response->getContent());

        $this->signIn();
        $both = $this->liveAd(['show_phone' => false, 'show_whatsapp' => true]);
        $this->postJson("/api/v1/ads/{$both->id}/contact")->assertJsonPath('data.phone', null)->assertJsonPath('data.whatsapp', '+201111234567');
    }

    public function test_t_c_e3_09_05_reveal_whatsapp_and_call_are_separate_events(): void
    {
        $ad = $this->liveAd();
        $user = $this->signIn();

        $this->postJson("/api/v1/ads/{$ad->id}/contact")->assertOk();
        $this->postJson("/api/v1/ads/{$ad->id}/contact-events", ['type' => 'whatsapp'])->assertOk();
        $this->postJson("/api/v1/ads/{$ad->id}/contact-events", ['type' => 'call'])->assertOk();

        $types = AdContactEvent::query()->where('ad_id', $ad->id)->where('user_id', $user->id)->orderBy('id')->pluck('type')->all();
        $this->assertSame(['reveal', 'whatsapp', 'call'], $types);

        $this->postJson("/api/v1/ads/{$ad->id}/contact-events", ['type' => 'reveal'])->assertStatus(422)->assertJsonPath('code', 'validation.failed');
        $this->postJson("/api/v1/ads/{$ad->id}/contact-events")->assertStatus(422);
        $this->assertSame(3, AdContactEvent::query()->count());
    }

    public function test_t_c_e3_09_06_contact_endpoints_are_throttled_per_user(): void
    {
        $ad = $this->liveAd();
        $this->signIn();

        for ($i = 0; $i < 30; $i++) {
            $this->postJson("/api/v1/ads/{$ad->id}/contact")->assertOk();
        }

        $this->postJson("/api/v1/ads/{$ad->id}/contact")->assertStatus(429)->assertJsonPath('code', 'http.too_many_requests');
        $this->postJson("/api/v1/ads/{$ad->id}/contact-events", ['type' => 'call'])->assertStatus(429);

        $this->signIn();
        $this->postJson("/api/v1/ads/{$ad->id}/contact")->assertOk();
    }

    public function test_t_c_e3_09_07_non_public_ads_answer_404_to_contact(): void
    {
        $this->signIn();

        foreach (['pending', 'paused', 'rejected', 'expired', 'suspended'] as $state) {
            $ad = Ad::factory()->{$state}()->create(['phone' => '+201001234567']);
            $this->postJson("/api/v1/ads/{$ad->id}/contact")->assertStatus(404);
            $this->postJson("/api/v1/ads/{$ad->id}/contact-events", ['type' => 'call'])->assertStatus(404);
        }

        $this->postJson('/api/v1/ads/999999/contact')->assertStatus(404);
        $this->assertSame(0, AdContactEvent::query()->count());
    }
}
