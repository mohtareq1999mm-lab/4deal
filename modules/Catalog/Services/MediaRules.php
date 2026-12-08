<?php

namespace Modules\Catalog\Services;

use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Modules\Catalog\FieldTypes\Video;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Settings\Settings;

/**
 * Media limits and the Laravel rules Epic 3's upload code applies (E2-04, D23, D24). An empty `max_files` or
 * `max_size_mb` is resolved against the public settings at call time, so a settings change reaches every field with no
 * value of its own. Images are JPG, PNG or WebP by content; uploaded video is MP4; video links are YouTube only.
 */
class MediaRules
{
    public const IMAGE_FORMATS = ['jpg', 'png', 'webp'];

    public const VIDEO_FORMATS = ['mp4'];

    private const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    private const VIDEO_MIMES = ['video/mp4'];

    /** youtube.com/watch?v=ID, youtu.be/ID and youtube.com/shorts/ID, with an 11 character id. */
    public const YOUTUBE_PATTERN = '~^https?://(?:(?:www\.|m\.)?youtube\.com/(?:watch\?(?:[^#]*&)?v=|shorts/)|youtu\.be/)[A-Za-z0-9_-]{11}(?:[?&#/].*)?$~D';

    public function __construct(private Settings $settings, private CategoryTree $tree) {}

    /**
     * The limits shown to the uploader, with settings applied where the field has no value.
     *
     * @param  array<string, mixed>  $settings  The field's own settings.
     * @return array<string, mixed>
     */
    public function limits(string $typeKey, array $settings): array
    {
        $isVideo = $this->isVideo($typeKey);
        $limits = [
            'max_files' => (int) ($settings['max_files'] ?? $this->settings->get($isVideo ? 'default_max_videos_per_ad' : 'default_max_images_per_ad')),
            'max_size_mb' => (int) ($settings['max_size_mb'] ?? $this->settings->get($isVideo ? 'max_video_size_mb' : 'max_image_size_mb')),
            'formats' => $isVideo ? self::VIDEO_FORMATS : self::IMAGE_FORMATS,
        ];

        return $isVideo ? ['mode' => $settings['mode'] ?? 'both', ...$limits, 'link_hosts' => ['youtube']] : $limits;
    }

    /**
     * Rules for one images or video field. `$attribute` is the request key holding the list: rules for the list (count)
     * and for each item (`$attribute.*`: size, type or link).
     *
     * @return array<string, list<mixed>>
     */
    public function forField(CategoryField $field, string $attribute = 'files'): array
    {
        $typeKey = $field->fieldType->key;

        if ($typeKey !== 'images' && $typeKey !== 'video') {
            throw new InvalidArgumentException("Field type [$typeKey] has no media rules.");
        }

        return $this->rules($typeKey, $field->settings ?? [], $attribute);
    }

    /**
     * Rules for the ad gallery of a category: the limits of its main category's system Images field, or the settings
     * alone when that category has none.
     *
     * @return array<string, list<mixed>>
     */
    public function forGallery(Category $category, string $attribute = 'gallery'): array
    {
        $field = $this->galleryField($category);
        $rules = $this->rules('images', (array) ($field['settings'] ?? []), $attribute);

        if ($field['is_required'] ?? false) {
            array_unshift($rules[$attribute], 'required');
            $rules[$attribute][] = 'min:1';
        }

        return $rules;
    }

    /**
     * The system Images field of the category's main category (Admin shape from the cached field map), or null.
     *
     * @return array<string, mixed>|null
     */
    public function galleryField(Category $category): ?array
    {
        $path = $this->tree->path($category->id) ?? [];

        if ($path === []) {
            return null;
        }

        foreach ($this->tree->ownFields()[$path[0]['id']] ?? [] as $field) {
            if ($field['is_system'] && $field['field_type'] === 'images') {
                return $field;
            }
        }

        return null;
    }

    /**
     * Rules for a list of files or links of the type, from the field's own settings.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, list<mixed>>
     */
    public function rules(string $typeKey, array $settings, string $attribute): array
    {
        $limits = $this->limits($typeKey, $settings);
        $kilobytes = 'max:'.($limits['max_size_mb'] * 1024);
        $upload = ['file', 'mimetypes:'.implode(',', $this->isVideo($typeKey) ? self::VIDEO_MIMES : self::IMAGE_MIMES), $kilobytes];
        $link = ['string', 'max:2048', 'regex:'.self::YOUTUBE_PATTERN];
        $item = match ($limits['mode'] ?? 'upload') {
            'link' => $link,
            'both' => [Rule::anyOf([$upload, $link])],
            default => $upload,
        };

        return [
            $attribute => ['array', 'max:'.$limits['max_files']],
            "$attribute.*" => $item,
        ];
    }

    private function isVideo(string $typeKey): bool
    {
        return $typeKey === 'video';
    }
}
