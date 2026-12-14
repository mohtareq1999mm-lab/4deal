<?php

namespace Tests\Unit\Catalog;

use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Modules\Catalog\FieldTypes\Images;
use Modules\Catalog\FieldTypes\Video;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Catalog\Models\FieldType;
use Modules\Catalog\Services\CategoryTree;
use Modules\Catalog\Services\MediaRules;
use Modules\Settings\Settings;
use Tests\TestCase;

class MediaRulesTest extends TestCase
{
    /**
     * @param  array<string, int>  $overrides
     */
    private function media(array $overrides = [], ?CategoryTree $tree = null): MediaRules
    {
        $values = $overrides + ['default_max_images_per_ad' => 10, 'max_image_size_mb' => 5, 'default_max_videos_per_ad' => 1, 'max_video_size_mb' => 50];
        $settings = $this->createStub(Settings::class);
        $settings->method('get')->willReturnCallback(fn (string $key) => $values[$key]);

        return new MediaRules($settings, $tree ?? $this->createStub(CategoryTree::class));
    }

    /**
     * @param  array<string, mixed>|null  $settings
     */
    private function field(string $type, ?array $settings): CategoryField
    {
        $field = new CategoryField(['settings' => $settings]);
        $field->setRelation('fieldType', (new FieldType)->forceFill(['key' => $type]));

        return $field;
    }

    /**
     * @param  array<string, list<mixed>>  $rules
     * @param  list<mixed>  $items
     */
    private function passes(array $rules, array $items): bool
    {
        return ! Validator::make(['files' => $items], $rules)->fails();
    }

    public function test_t_c_e2_04_03_media_rules_refuse_too_many_ids_and_anything_that_is_not_an_id(): void
    {
        $rules = $this->media()->forField($this->field('images', ['max_files' => 2, 'max_size_mb' => 1]));

        $this->assertTrue($this->passes($rules, [11, 12]));
        $this->assertTrue($this->passes($rules, [11]));
        $this->assertFalse($this->passes($rules, [11, 12, 13]), 'three ids over a limit of two');
        $this->assertFalse($this->passes($rules, [0]));
        $this->assertFalse($this->passes($rules, ['a.jpg']), 'a file name is not an upload id');
        $this->assertFalse($this->passes($rules, ['https://example.com/a.jpg']), 'an image field takes uploads only');
    }

    public function test_t_c_e2_04_03_planned_files_are_refused_over_count_size_or_format(): void
    {
        $rules = $this->media()->plannedFileRules('images', ['max_files' => 2, 'max_size_mb' => 1]);
        $file = fn (string $mime, int $size = 1000, string $kind = 'image'): array => ['kind' => $kind, 'size' => $size, 'mime' => $mime];

        $this->assertTrue($this->passes($rules, [$file('image/jpeg'), $file('image/png')]));
        $this->assertTrue($this->passes($rules, [$file('image/webp', 1024 * 1024)]));
        $this->assertFalse($this->passes($rules, [$file('image/jpeg'), $file('image/png'), $file('image/webp')]), 'three files over a limit of two');
        $this->assertFalse($this->passes($rules, [$file('image/png', 1024 * 1024 + 1)]), 'over 1 MB');
        $this->assertFalse($this->passes($rules, [$file('image/gif')]), 'GIF is not allowed');
        $this->assertFalse($this->passes($rules, [$file('video/mp4', 1000, 'video')]));
        $this->assertFalse($this->passes($rules, []), 'nothing planned');
        $this->assertFalse($this->passes($rules, [$file('image/png', 0)]));
    }

    public function test_t_c_e2_04_03_a_field_without_limits_uses_the_settings(): void
    {
        $media = $this->media(['default_max_images_per_ad' => 1, 'max_image_size_mb' => 1]);
        $rules = $media->forField($this->field('images', null));
        $planned = $media->plannedFileRules('images', []);

        $this->assertTrue($this->passes($rules, [1]));
        $this->assertFalse($this->passes($rules, [1, 2]));
        $this->assertFalse($this->passes($planned, [['kind' => 'image', 'size' => 1024 * 1024 + 1, 'mime' => 'image/png']]));
    }

    public function test_t_c_e2_04_04_video_mode_upload_link_or_both_and_youtube_only(): void
    {
        $links = ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://youtube.com/watch?feature=share&v=dQw4w9WgXcQ', 'https://youtu.be/dQw4w9WgXcQ', 'https://www.youtube.com/shorts/dQw4w9WgXcQ', 'https://m.youtube.com/watch?v=dQw4w9WgXcQ'];
        $notLinks = ['https://vimeo.com/123456789', 'https://evil.com/?u=https://youtu.be/dQw4w9WgXcQ', 'https://youtube.com.evil.com/watch?v=dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=short', 'https://www.youtube.com/@channel', 'javascript:alert(1)', 'youtu.be/dQw4w9WgXcQ'];

        $upload = $this->media()->forField($this->field('video', ['mode' => 'upload']));
        $link = $this->media()->forField($this->field('video', ['mode' => 'link']));
        $both = $this->media()->forField($this->field('video', ['mode' => 'both']));

        $this->assertTrue($this->passes($upload, [7]));
        $this->assertFalse($this->passes($upload, [$links[0]]));

        foreach ($links as $url) {
            $this->assertTrue($this->passes($link, [$url]), $url);
            $this->assertTrue($this->passes($both, [$url]), $url);
        }

        foreach ($notLinks as $url) {
            $this->assertFalse($this->passes($link, [$url]), $url);
            $this->assertFalse($this->passes($both, [$url]), $url);
        }

        $this->assertFalse($this->passes($link, [7]));
        $this->assertTrue($this->passes($both, [7]));
        $this->assertFalse($this->passes($both, [$links[0], $links[1]]), 'one video by default: the setting applies');
        $this->assertTrue($this->passes($this->media(['default_max_videos_per_ad' => 2])->forField($this->field('video', ['mode' => 'both'])), [$links[0], 7]));
        $this->assertSame('both', $this->media()->limits('video', [])['mode'], 'no mode stored means both');
    }

    public function test_t_c_e2_04_04_planned_video_files_are_mp4_within_the_size_and_never_in_link_mode(): void
    {
        $mp4 = ['kind' => 'video', 'size' => 1000, 'mime' => 'video/mp4'];
        $upload = $this->media()->plannedFileRules('video', ['mode' => 'upload']);

        $this->assertTrue($this->passes($upload, [$mp4]));
        $this->assertFalse($this->passes($upload, [['kind' => 'video', 'size' => 51 * 1024 * 1024, 'mime' => 'video/mp4']]), 'over 50 MB from the setting');
        $this->assertFalse($this->passes($upload, [['kind' => 'image', 'size' => 1000, 'mime' => 'image/png']]));
        $this->assertFalse($this->passes($upload, [['kind' => 'video', 'size' => 1000, 'mime' => 'video/webm']]));
        $this->assertFalse($this->passes($this->media()->plannedFileRules('video', ['mode' => 'link']), [$mp4]), 'link mode takes no upload');
    }

    public function test_t_c_e2_04_04_video_mode_and_limits_are_checked_in_the_settings_rules(): void
    {
        $passes = fn (array $settings): bool => ! Validator::make($settings, (new Video)->settingsRules())->fails();

        $this->assertTrue($passes(['mode' => 'link', 'max_files' => 3, 'max_size_mb' => 200]));
        $this->assertFalse($passes(['mode' => 'stream']));
        $this->assertFalse($passes(['max_files' => 11]));
        $this->assertFalse($passes(['max_size_mb' => 201]));
        $this->assertSame(['max_files' => 3, 'max_size_mb' => 7, 'mode' => 'both'], (new Video)->castSettings(['max_files' => '3', 'max_size_mb' => '7', 'mode' => 'both']));

        $images = fn (array $settings): bool => ! Validator::make($settings, (new Images)->settingsRules())->fails();

        $this->assertTrue($images([]));
        $this->assertTrue($images(['max_files' => null, 'max_size_mb' => null]));
        $this->assertTrue($images(['max_files' => 30, 'max_size_mb' => 20]));
        $this->assertFalse($images(['max_files' => 0]));
        $this->assertFalse($images(['max_files' => 31]));
        $this->assertFalse($images(['max_size_mb' => 21]));
        $this->assertFalse($images(['max_size_mb' => 1.5]));
        $this->assertFalse($images(['max_files' => 'many']));
    }

    public function test_media_rules_refuse_a_field_that_is_not_images_or_video(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->media()->forField($this->field('short_text', null));
    }

    public function test_t_c_e2_04_10_gallery_over_new_limits_is_refused_at_next_validation(): void
    {
        $category = new Category;
        $category->id = 7;

        $tree = $this->createStub(CategoryTree::class);
        $tree->method('path')->willReturn([['id' => 1]]);
        $field = fn (array $settings): array => ['id' => 5, 'is_system' => true, 'field_type' => 'images', 'settings' => $settings];

        $tree->method('ownFields')->willReturnOnConsecutiveCalls([1 => [$field(['max_files' => 3])]], [1 => [$field(['max_files' => 2])]], [1 => [$field(['max_size_mb' => 1])]]);
        $media = $this->media(tree: $tree);

        $this->assertTrue($this->passes($media->forGallery($category, 'files'), [1, 2, 3]), 'three ids fit a limit of three');
        $this->assertFalse($this->passes($media->forGallery($category, 'files'), [1, 2, 3]), 'the same ids are refused after the limit drops to two');
        $this->assertFalse($this->passes($media->plannedFileRules('images', (array) $media->galleryField($category)['settings']), [['kind' => 'image', 'size' => 1024 * 1024 + 1, 'mime' => 'image/png']]), 'and an oversize image after the size drops');
    }

    public function test_gallery_without_a_system_field_follows_the_settings(): void
    {
        $category = new Category;
        $category->id = 7;
        $tree = $this->createStub(CategoryTree::class);
        $tree->method('path')->willReturn([['id' => 1]]);
        $tree->method('ownFields')->willReturn([]);
        $rules = $this->media(['default_max_images_per_ad' => 1], $tree)->forGallery($category, 'files');

        $this->assertFalse($this->passes($rules, [1, 2]));
    }

    public function test_youtube_link_with_a_trailing_newline_is_refused(): void
    {
        $rules = $this->media()->forField($this->field('video', ['mode' => 'link']));

        $this->assertTrue($this->passes($rules, ['https://youtu.be/dQw4w9WgXcQ']));
        $this->assertFalse($this->passes($rules, ["https://youtu.be/dQw4w9WgXcQ\n"]));
    }

    public function test_gallery_is_required_with_at_least_one_image_when_the_system_field_is_required(): void
    {
        $category = new Category;
        $category->id = 7;
        $tree = $this->createStub(CategoryTree::class);
        $tree->method('path')->willReturn([['id' => 1]]);
        $tree->method('ownFields')->willReturn([1 => [['is_system' => true, 'field_type' => 'images', 'is_required' => true, 'settings' => null]]]);
        $rules = $this->media([], $tree)->forGallery($category, 'files');

        $this->assertFalse($this->passes($rules, []), 'an empty gallery is refused');
        $this->assertTrue($this->passes($rules, [1]));
        $this->assertContains('required', $rules['files']);
    }

    public function test_t_c_e3_01_12_a_limit_of_zero_blocks_uploads_and_youtube_links(): void
    {
        $media = $this->media();
        $settings = ['mode' => 'both', 'max_files' => 0];

        $this->assertFalse($this->passes($media->rules('video', $settings, 'files'), ['https://youtu.be/dQw4w9WgXcQ']), 'a link counts in the same list');
        $this->assertFalse($this->passes($media->rules('video', $settings, 'files'), [7]));
        $this->assertFalse($this->passes($media->plannedFileRules('video', $settings), [['kind' => 'video', 'size' => 1000, 'mime' => 'video/mp4']]));
        $this->assertTrue($this->passes($media->rules('video', ['mode' => 'both', 'max_files' => 1], 'files'), ['https://youtu.be/dQw4w9WgXcQ']), 'a field with its own limit still allows links');
    }
}
