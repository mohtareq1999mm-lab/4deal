<?php

namespace Tests\Unit\Catalog;

use Illuminate\Http\UploadedFile;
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
    /** @var list<string> */
    private array $temp = [];

    protected function tearDown(): void
    {
        foreach ($this->temp as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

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
     * A real file on disk, so the type is read from its content and not from the name.
     */
    private function file(string $name, string $bytes, int $padKb = 0): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'media');
        file_put_contents($path, $bytes.str_repeat("\0", $padKb * 1024));
        $this->temp[] = $path;

        return new UploadedFile($path, $name, null, null, true);
    }

    private function image(string $format, string $name, int $padKb = 0): UploadedFile
    {
        $canvas = imagecreatetruecolor(8, 8);
        ob_start();
        match ($format) {
            'png' => imagepng($canvas),
            'jpg' => imagejpeg($canvas),
            'webp' => imagewebp($canvas),
            'gif' => imagegif($canvas),
        };

        return $this->file($name, (string) ob_get_clean(), $padKb);
    }

    private function mp4(string $name, int $padKb = 0): UploadedFile
    {
        return $this->file($name, "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41", $padKb);
    }

    /**
     * @param  array<string, list<mixed>>  $rules
     * @param  list<mixed>  $items
     */
    private function passes(array $rules, array $items): bool
    {
        return ! Validator::make(['files' => $items], $rules)->fails();
    }

    public function test_t_c_e2_04_03_media_rules_refuse_too_many_too_large_and_wrong_type(): void
    {
        $rules = $this->media()->forField($this->field('images', ['max_files' => 2, 'max_size_mb' => 1]));

        $this->assertTrue($this->passes($rules, [$this->image('jpg', 'a.jpg'), $this->image('png', 'b.png')]));
        $this->assertTrue($this->passes($rules, [$this->image('webp', 'c.webp')]));
        $this->assertFalse($this->passes($rules, [$this->image('jpg', 'a.jpg'), $this->image('png', 'b.png'), $this->image('webp', 'c.webp')]), 'three files over a limit of two');
        $this->assertFalse($this->passes($rules, [$this->image('png', 'big.png', 1100)]), 'over 1 MB');
        $this->assertFalse($this->passes($rules, [$this->image('gif', 'a.gif')]), 'GIF is not allowed');
        $this->assertFalse($this->passes($rules, [$this->file('fake.png', 'plain text pretending to be a picture')]), 'type is read from content, not from the name');
        $this->assertFalse($this->passes($rules, [$this->mp4('clip.mp4')]));
        $this->assertFalse($this->passes($rules, ['https://example.com/a.jpg']), 'an image field takes uploads only');
    }

    public function test_t_c_e2_04_03_a_field_without_limits_uses_the_settings(): void
    {
        $rules = $this->media(['default_max_images_per_ad' => 1, 'max_image_size_mb' => 1])->forField($this->field('images', null));

        $this->assertTrue($this->passes($rules, [$this->image('png', 'a.png')]));
        $this->assertFalse($this->passes($rules, [$this->image('png', 'a.png'), $this->image('png', 'b.png')]));
        $this->assertFalse($this->passes($rules, [$this->image('png', 'big.png', 1100)]));
    }

    public function test_t_c_e2_04_04_video_mode_upload_link_or_both_and_youtube_only(): void
    {
        $links = ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://youtube.com/watch?feature=share&v=dQw4w9WgXcQ', 'https://youtu.be/dQw4w9WgXcQ', 'https://www.youtube.com/shorts/dQw4w9WgXcQ', 'https://m.youtube.com/watch?v=dQw4w9WgXcQ'];
        $notLinks = ['https://vimeo.com/123456789', 'https://evil.com/?u=https://youtu.be/dQw4w9WgXcQ', 'https://youtube.com.evil.com/watch?v=dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=short', 'https://www.youtube.com/@channel', 'javascript:alert(1)', 'youtu.be/dQw4w9WgXcQ'];

        $upload = $this->media()->forField($this->field('video', ['mode' => 'upload']));
        $link = $this->media()->forField($this->field('video', ['mode' => 'link']));
        $both = $this->media()->forField($this->field('video', ['mode' => 'both']));

        $this->assertTrue($this->passes($upload, [$this->mp4('a.mp4')]));
        $this->assertFalse($this->passes($upload, [$links[0]]));
        $this->assertFalse($this->passes($upload, [$this->file('a.mp4', 'not a video at all')]), 'type is read from content');
        $this->assertFalse($this->passes($upload, [$this->image('png', 'a.png')]));
        $this->assertFalse($this->passes($upload, [$this->mp4('big.mp4', 51 * 1024)]), 'over 50 MB from the setting');

        foreach ($links as $url) {
            $this->assertTrue($this->passes($link, [$url]), $url);
            $this->assertTrue($this->passes($both, [$url]), $url);
        }

        foreach ($notLinks as $url) {
            $this->assertFalse($this->passes($link, [$url]), $url);
            $this->assertFalse($this->passes($both, [$url]), $url);
        }

        $this->assertFalse($this->passes($link, [$this->mp4('a.mp4')]));
        $this->assertTrue($this->passes($both, [$this->mp4('a.mp4')]));
        $this->assertFalse($this->passes($both, [$this->image('png', 'a.png')]));
        $this->assertFalse($this->passes($both, [$links[0], $links[1]]), 'one video by default: the setting applies');
        $this->assertTrue($this->passes($this->media(['default_max_videos_per_ad' => 2])->forField($this->field('video', ['mode' => 'both'])), [$links[0], $this->mp4('a.mp4')]));
        $this->assertSame('both', $this->media()->limits('video', [])['mode'], 'no mode stored means both');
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
        $gallery = [$this->image('jpg', 'a.jpg'), $this->image('jpg', 'b.jpg'), $this->image('jpg', 'c.jpg')];
        $category = new Category;
        $category->id = 7;

        $tree = $this->createStub(CategoryTree::class);
        $tree->method('path')->willReturn([['id' => 1]]);
        $field = fn (array $settings): array => ['id' => 5, 'is_system' => true, 'field_type' => 'images', 'settings' => $settings];

        $tree->method('ownFields')->willReturnOnConsecutiveCalls([1 => [$field(['max_files' => 3])]], [1 => [$field(['max_files' => 2])]], [1 => [$field(['max_size_mb' => 1])]]);
        $media = $this->media(tree: $tree);

        $this->assertTrue($this->passes($media->forGallery($category, 'files'), $gallery), 'three images fit a limit of three');
        $this->assertFalse($this->passes($media->forGallery($category, 'files'), $gallery), 'the same images are refused after the limit drops to two');
        $this->assertFalse($this->passes($media->forGallery($category, 'files'), [$this->image('png', 'big.png', 1100)]), 'and an oversize image after the size drops');
    }

    public function test_gallery_without_a_system_field_follows_the_settings(): void
    {
        $category = new Category;
        $category->id = 7;
        $tree = $this->createStub(CategoryTree::class);
        $tree->method('path')->willReturn([['id' => 1]]);
        $tree->method('ownFields')->willReturn([]);
        $rules = $this->media(['default_max_images_per_ad' => 1], $tree)->forGallery($category, 'files');

        $this->assertFalse($this->passes($rules, [$this->image('jpg', 'a.jpg'), $this->image('jpg', 'b.jpg')]));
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
        $this->assertTrue($this->passes($rules, [$this->image('jpg', 'a.jpg')]));
        $this->assertContains('required', $rules['files']);
    }
}
