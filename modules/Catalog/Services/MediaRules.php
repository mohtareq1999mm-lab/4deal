<?php

namespace Modules\Catalog\Services;

use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Modules\Catalog\FieldTypes\Video;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Models\CategoryField;
use Modules\Settings\Settings;

/**
 * Media limits and the Laravel rules Epic 3's upload code applies (E2-04, D23, D24, D37, D38). An empty `max_files` or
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
     * alone when that category has none. `$caps` are the counts of a paid ad (see `withCap`).
     *
     * @param  array{images: int|null, videos: int|null}|null  $caps
     * @return array<string, list<mixed>>
     */
    public function forGallery(Category $category, string $attribute = 'gallery', ?array $caps = null): array
    {
        $field = $this->galleryField($category);
        $rules = $this->rules('images', $this->withCap('images', (array) ($field['settings'] ?? []), $caps), $attribute);

        if ($field['is_required'] ?? false) {
            array_unshift($rules[$attribute], 'required');
            $rules[$attribute][] = 'min:1';
        }

        return $rules;
    }

    /**
     * The count limit of a paid ad (PLAN D3): the subscription's cap for this kind (its ad number, else its package default)
     * replaces the field's own `max_files`, so the order is ad number, package, category field, settings. A null cap, or a
     * free ad (`$caps` null), leaves the field and settings order alone. Size and formats are never changed.
     *
     * @param  array<string, mixed>  $settings  The field's own settings.
     * @param  array{images: int|null, videos: int|null}|null  $caps
     * @return array<string, mixed>
     */
    public function withCap(string $typeKey, array $settings, ?array $caps): array
    {
        $cap = in_array($typeKey, ['images', 'video'], true) ? ($caps[$this->isVideo($typeKey) ? 'videos' : 'images'] ?? null) : null;

        return $cap === null ? $settings : ['max_files' => $cap] + $settings;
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
     * Rules for the list a client sends with an ad (D37, D38): upload ids (or ids of media kept from the live ad) and,
     * for a video link or both mode, YouTube links. Links count in the same `max_files` list, so a limit of 0 blocks
     * links too. Size and format are checked on the stored object, not here (see plannedFileRules).
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, list<mixed>>
     */
    public function rules(string $typeKey, array $settings, string $attribute): array
    {
        $limits = $this->limits($typeKey, $settings);
        $id = ['integer', 'min:1'];
        $link = ['string', 'max:2048', 'regex:'.self::YOUTUBE_PATTERN];
        $item = match ($limits['mode'] ?? 'upload') {
            'link' => $link,
            'both' => [Rule::anyOf([$id, $link])],
            default => $id,
        };

        return [
            $attribute => ['array', 'max:'.$limits['max_files']],
            "$attribute.*" => $item,
        ];
    }

    /**
     * Key-based check of the files a user plans to upload, as `{kind, size, mime}` items under `$attribute`: count,
     * size and format against the limits, before any URL is issued. A video field in link mode takes no upload.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, list<mixed>>
     */
    public function plannedFileRules(string $typeKey, array $settings, string $attribute = 'files'): array
    {
        $limits = $this->limits($typeKey, $settings);
        $maxFiles = ($limits['mode'] ?? 'upload') === 'link' ? 0 : $limits['max_files'];

        return [
            $attribute => ['required', 'array', 'min:1', 'max:'.$maxFiles],
            "$attribute.*.kind" => ['required', Rule::in([$this->isVideo($typeKey) ? 'video' : 'image'])],
            "$attribute.*.size" => ['required', 'integer', 'min:1', 'max:'.($limits['max_size_mb'] * 1024 * 1024)],
            "$attribute.*.mime" => ['required', 'string', Rule::in($this->allowedMimes($typeKey))],
        ];
    }

    /**
     * Content types a stored object may have: images are JPG, PNG or WebP, uploaded video is MP4.
     *
     * @return list<string>
     */
    public function allowedMimes(string $typeKey): array
    {
        return $this->isVideo($typeKey) ? self::VIDEO_MIMES : self::IMAGE_MIMES;
    }

    /**
     * The media field a planned upload targets, resolved against the category's merged form: the gallery when
     * `$fieldId` is null, else a visible images or video field on the category or an ancestor. Null when there is none.
     *
     * @return array{type: string, settings: array<string, mixed>}|null
     */
    public function target(Category $category, ?int $fieldId): ?array
    {
        if ($fieldId === null) {
            return ['type' => 'images', 'settings' => (array) ($this->galleryField($category)['settings'] ?? [])];
        }

        foreach ($this->tree->path($category->id) ?? [] as $level) {
            foreach ($this->tree->ownFields()[$level['id']] ?? [] as $field) {
                if ($field['id'] === $fieldId && ! $field['is_hidden'] && ! $field['is_system'] && in_array($field['field_type'], ['images', 'video'], true)) {
                    return ['type' => $field['field_type'], 'settings' => (array) $field['settings']];
                }
            }
        }

        return null;
    }

    private function isVideo(string $typeKey): bool
    {
        return $typeKey === 'video';
    }
}
