<?php

namespace Tests\Integration\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Services\CategoryTree;
use Modules\Catalog\Services\MediaRules;
use Modules\Settings\Settings;
use Modules\Settings\SettingsRegistry;
use Tests\TestCase;

class MediaLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        app(CategoryTree::class)->forget();
    }

    public function test_t_c_e2_04_02_empty_limits_follow_the_settings_and_their_changes(): void
    {
        $main = Category::factory()->create();
        $sub = Category::factory()->childOf($main)->create();
        CategoryField::factory()->for($main)->ofType('images')->system()->create(['settings' => null]);
        CategoryField::factory()->for($sub)->ofType('video')->create(['settings' => ['mode' => 'upload', 'max_size_mb' => 20]]);
        CategoryField::factory()->for($sub)->ofType('images')->create(['settings' => ['max_files' => 3]]);
        $media = app(MediaRules::class);
        $settings = app(Settings::class);

        $this->assertSame(['max_files' => 10, 'max_size_mb' => 5, 'formats' => ['jpg', 'png', 'webp']], $media->limits('images', (array) $media->galleryField($sub)['settings']));
        $this->assertSame(['mode' => 'upload', 'max_files' => 1, 'max_size_mb' => 20, 'formats' => ['mp4'], 'link_hosts' => ['youtube']], $media->limits('video', ['mode' => 'upload', 'max_size_mb' => 20]));

        $this->assertSame(['gallery', 'gallery.*'], array_keys($media->forGallery($sub)));

        $settings->set('default_max_images_per_ad', 15);
        $settings->set('max_image_size_mb', 8);
        $settings->set('default_max_videos_per_ad', 3);
        $settings->set('max_video_size_mb', 120);

        $gallery = $media->limits('images', (array) $media->galleryField($sub)['settings']);
        $this->assertSame([15, 8], [$gallery['max_files'], $gallery['max_size_mb']], 'a settings change reaches a field with empty limits');
        $own = $media->limits('images', ['max_files' => 3]);
        $this->assertSame([3, 8], [$own['max_files'], $own['max_size_mb']], 'a limit set on the field is kept, the empty one follows');
        $video = $media->limits('video', ['mode' => 'upload', 'max_size_mb' => 20]);
        $this->assertSame([3, 20], [$video['max_files'], $video['max_size_mb']]);

        $this->getJson("/api/v1/categories/{$sub->id}/form")->assertOk()
            ->assertJsonPath('data.gallery.limits.max_files', 15)
            ->assertJsonPath('data.gallery.limits.max_size_mb', 8)
            ->assertJsonPath('data.fields.0.limits.max_size_mb', 20);
    }

    public function test_t_c_e2_04_08_default_max_videos_per_ad_setting_exists_with_limits(): void
    {
        $definition = SettingsRegistry::find('default_max_videos_per_ad');

        $this->assertSame(['int', 1, 1, 10, true], [$definition->type, $definition->default, $definition->min, $definition->max, $definition->public]);
        $this->assertSame(1, app(Settings::class)->get('default_max_videos_per_ad'));

        $this->getJson('/api/v1/settings/public')->assertOk()->assertJsonPath('data.default_max_videos_per_ad', 1);
    }

    public function test_gallery_field_command_creates_the_missing_field_once_and_clears_the_cache(): void
    {
        $withField = Category::factory()->create();
        $withoutField = Category::factory()->create();
        $sub = Category::factory()->childOf($withoutField)->create();
        CategoryField::factory()->for($withField)->ofType('images')->system()->create();

        $this->assertNull($this->getJson("/api/v1/categories/{$sub->id}/form")->json('data.gallery'));

        $this->artisan('catalog:ensure-gallery-fields')->expectsOutput('1 system Images fields created.')->assertSuccessful();
        $this->artisan('catalog:ensure-gallery-fields')->expectsOutput('0 system Images fields created.')->assertSuccessful();

        $this->assertSame(1, CategoryField::where('category_id', $withoutField->id)->where('is_system', true)->count());
        $this->assertSame(0, CategoryField::where('category_id', $sub->id)->count());
        $this->assertNotNull($this->getJson("/api/v1/categories/{$sub->id}/form")->json('data.gallery'));
    }
}
