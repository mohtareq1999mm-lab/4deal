<?php

namespace Modules\Ads\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Ads\Enums\ReviewType;
use Modules\Ads\Models\Ad;
use Modules\Ads\Support\AdSnapshot;
use Modules\Catalog\Services\CategoryFieldValidator;

/**
 * One item of the review queue (E3-02 frontend contract). Load `category`, `user`, `openRevision`, `fieldValues` and `media` first.
 *
 * @property Ad $resource
 */
class ReviewQueueItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ad = $this->resource;

        return [
            'ad_id' => $ad->id,
            ...self::diff($ad),
            'owner' => ['id' => $ad->user_id, 'name' => $ad->user->name],
            'category' => ['id' => $ad->category_id, 'name' => $ad->category->getTranslation('name', app()->getLocale()) ?: $ad->category->getTranslation('name', 'ar')],
        ];
    }

    /**
     * What waits for review and how it differs from the live version. A new ad has nothing to compare, so `current`
     * and `proposed` are empty; a revision lists the fields it changes.
     *
     * @return array{type: string, submitted_at: string|null, current: object, proposed: object, changed: list<string>}
     */
    public static function diff(Ad $ad): array
    {
        $type = ReviewType::of($ad);
        $revision = $ad->openRevision;
        $payload = $revision === null ? [] : $revision->payload;
        $current = [];
        $changed = [];

        $snapshot = $revision === null ? [] : AdSnapshot::of($ad, app(CategoryFieldValidator::class)->fieldTypes($ad->category));

        foreach ($payload as $field => $proposed) {
            $current[$field] = $snapshot[$field] ?? null;

            if (! AdSnapshot::same($current[$field], $proposed)) {
                $changed[] = $field;
            }
        }

        return [
            'type' => $type->value,
            'submitted_at' => ($revision === null ? $ad->submitted_at : $revision->submitted_at)?->toIso8601String(),
            'current' => (object) $current,
            'proposed' => (object) $payload,
            'changed' => $changed,
        ];
    }
}
