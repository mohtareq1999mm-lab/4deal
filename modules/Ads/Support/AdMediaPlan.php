<?php

namespace Modules\Ads\Support;

use Illuminate\Support\Collection;
use Modules\Ads\Models\MediaUpload;

/**
 * The gallery and the media fields of a clean ad input as ordered rows (an upload id or a video link each), and the
 * rows of `ad_media` they become. Used by create, edit, replace and revision approval.
 */
final class AdMediaPlan
{
    /**
     * @param  array{gallery: list<int>, values: array<int, mixed>}  $clean
     * @param  array<int, string>  $types  Field type key by field id.
     * @return array{rows: list<array{field: int|null, upload: int|null, link: string|null, position: int}>, uploads: array<int, int|null>, slots: list<int|null>}
     */
    public static function of(array $clean, array $types): array
    {
        $rows = [];
        $uploads = [];
        $slots = [[null, $clean['gallery']]];

        foreach ($types as $fieldId => $type) {
            if (in_array($type, AdFieldValues::MEDIA_TYPES, true)) {
                $slots[] = [$fieldId, (array) ($clean['values'][$fieldId] ?? [])];
            }
        }

        foreach ($slots as [$fieldId, $items]) {
            foreach (array_values($items) as $position => $item) {
                $isUpload = is_int($item) || ctype_digit((string) $item);
                $rows[] = ['field' => $fieldId, 'upload' => $isUpload ? (int) $item : null, 'link' => $isUpload ? null : (string) $item, 'position' => $position];

                if ($isUpload) {
                    $uploads[(int) $item] = $fieldId;
                }
            }
        }

        return ['rows' => $rows, 'uploads' => $uploads, 'slots' => array_column($slots, 0)];
    }

    /**
     * @param  array{field: int|null, upload: int|null, link: string|null, position: int}  $row
     * @param  Collection<int, MediaUpload>  $uploads
     * @return array<string, mixed>
     */
    public static function mediaRow(array $row, Collection $uploads): array
    {
        $upload = $row['upload'] === null ? null : $uploads->get($row['upload']);

        return [
            'category_field_id' => $row['field'],
            'media_upload_id' => $upload?->id,
            'kind' => $upload === null ? 'video' : $upload->kind,
            'path' => $upload?->path,
            'link' => $row['link'],
            'size' => $upload?->declared_size,
            'mime' => $upload?->declared_mime,
            'position' => $row['position'],
        ];
    }
}
