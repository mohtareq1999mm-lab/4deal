<?php

namespace Tests\Feature\Settings;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Settings\Settings;
use Tests\TestCase;

class PublicSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_t_c_e1_06_08_public_endpoint_returns_limits(): void
    {
        app(Settings::class)->set('default_max_images_per_ad', 12);

        $this->getJson('/api/v1/settings/public')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.default_max_images_per_ad', 12)
            ->assertJsonPath('data.max_image_size_mb', 5)
            ->assertJsonPath('data.default_max_videos_per_ad', 1)
            ->assertJsonMissingPath('data.payment_methods');
    }

    public function test_t_c_e1_06_10_kill_switches_default_on_and_can_be_turned_off(): void
    {
        $this->getJson('/api/v1/settings/public')
            ->assertJsonPath('data.google_sign_in_enabled', true)
            ->assertJsonPath('data.registrations_enabled', true);

        app(Settings::class)->set('google_sign_in_enabled', false);

        $this->getJson('/api/v1/settings/public')->assertJsonPath('data.google_sign_in_enabled', false);
    }
}
