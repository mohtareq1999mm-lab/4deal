<?php

namespace Modules\Ads\Support;

use Modules\Ads\Models\Ad;

/**
 * The approved content of an ad in the same shape as a revision payload (see `AdEditService`): the ad attributes of
 * `AdInput`, `values` (field id to value, media fields as lists of upload ids or links), `gallery` (upload ids) and
 * `category_id`. The review queue diffs a payload against it key by key. Load `fieldValues` and `media` first.
 */
final class AdSnapshot
{
    /**
     * @param  array<int, string>  $types  Field type key by field id.
     * @return array<string, mixed>
     */
    public static function of(Ad $ad, array $types): array
    {
        $values = AdFieldValues::fromRows($ad->fieldValues, $types);
        $gallery = [];

        foreach ($ad->media as $item) {
            $reference = $item->media_upload_id ?? $item->link;

            if ($item->category_field_id === null) {
                $gallery[] = $reference;
            } elseif (isset($types[$item->category_field_id])) {
                $values[$item->category_field_id][] = $reference;
            }
        }

        return [
            'category_id' => $ad->category_id,
            'title' => $ad->title,
            'description' => $ad->description,
            'price' => $ad->price,
            'area_id' => $ad->area_id,
            'phone' => $ad->phone,
            'whatsapp' => $ad->whatsapp,
            'show_phone' => $ad->show_phone,
            'show_whatsapp' => $ad->show_whatsapp,
            'values' => $values,
            'gallery' => $gallery,
        ];
    }

    /**
     * Equality for a diff: scalars strictly, arrays by their keys and values whatever the key order.
     */
    public static function same(mixed $current, mixed $proposed): bool
    {
        if (is_array($current) && is_array($proposed)) {
            ksort($current);
            ksort($proposed);

            return $current == $proposed;
        }

        return $current === $proposed;
    }
}
