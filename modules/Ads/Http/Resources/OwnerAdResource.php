<?php

namespace Modules\Ads\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Enums\SuspensionMode;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdMedia;
use Modules\Ads\Services\AdEditService;
use Modules\Ads\Services\AdReviewService;
use Modules\Ads\Services\AllowanceService;
use Modules\Ads\Services\StoppedAdService;
use Modules\Ads\Support\AdFieldValues;
use Modules\Catalog\Services\CategoryFieldValidator;
use Modules\Locations\Services\LocationRules;

/**
 * An ad as its owner sees it (E3-01 frontend contract). Load `category`, `fieldValues`, `media`, `openRevision`, `latestRevision` and `subscription` first.
 *
 * @property Ad $resource
 */
class OwnerAdResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ad = $this->resource;
        $language = app()->getLocale();
        $types = app(CategoryFieldValidator::class)->fieldTypes($ad->category);
        $media = $ad->media->groupBy(fn (AdMedia $item): int => (int) $item->category_field_id)->all();
        $revision = $ad->openRevision ?? ($ad->latestRevision?->status === 'rejected' ? $ad->latestRevision : null);
        $renewableAt = app(AllowanceService::class)->renewableAt($ad);

        return [
            'id' => $ad->id,
            'status' => $ad->status->value,
            'source' => $ad->source,
            'subscription_id' => $ad->subscription_id,
            'subscription_position' => $ad->subscription_position,
            'show_on_home_page' => $ad->show_on_home_page,
            'home_page_status' => $ad->currentHomePlacement !== null ? 'placed' : ($ad->show_on_home_page ? 'nominated' : 'not_nominated'),
            'rights' => $ad->subscription === null ? null : [
                'top_of_category' => $ad->subscription->top_of_category,
                'related_ads' => $ad->subscription->related_ads,
                'home_page' => $ad->show_on_home_page,
            ],
            'title' => $ad->title,
            'description' => $ad->description,
            'price' => $ad->price,
            'category' => ['id' => $ad->category_id, 'name' => $ad->category->getTranslation('name', $language) ?: $ad->category->getTranslation('name', 'ar')],
            'area' => app(LocationRules::class)->describeArea($ad->area_id, $language),
            'contact' => ['phone' => $ad->phone, 'whatsapp' => $ad->whatsapp, 'show_phone' => $ad->show_phone, 'show_whatsapp' => $ad->show_whatsapp],
            'values' => (object) AdFieldValues::fromRows($ad->fieldValues, $types),
            'gallery' => $this->files($media[0] ?? null),
            'media' => (object) array_map(fn ($items): array => $this->files($items), array_diff_key($media, [0 => true])),
            'published_at' => $ad->published_at?->toIso8601String(),
            'expires_at' => $ad->expires_at?->toIso8601String(),
            'stopped_at' => $ad->stopped_at?->toIso8601String(),
            'grace_ends_at' => $ad->stopped_at?->copy()->addDays(StoppedAdService::GRACE_DAYS)->toIso8601String(),
            'needs_edit' => $ad->needs_edit === null ? null : (object) $ad->needs_edit,
            'renewable_at' => $renewableAt?->toIso8601String(),
            'open_revision' => $revision === null ? null : ['id' => $revision->id, 'type' => $revision->type, 'status' => $revision->status, 'submitted_at' => $revision->submitted_at?->toIso8601String(), 'proposed' => (object) $revision->payload, 'reason' => $revision->reason],
            'rejection_reason' => $ad->status === AdStatus::Rejected ? $ad->rejection_reason : null,
            'suspension' => $ad->status === AdStatus::Suspended ? ['mode' => $ad->suspension_mode, 'reason' => $ad->suspension_reason, 'corrections_left' => $ad->suspension_mode === SuspensionMode::Correction->value ? max(0, AdReviewService::MAX_CORRECTIONS - $ad->correction_count) : 0] : null,
            'free_resubmit' => app(AdEditService::class)->freeResubmit($ad),
            'can_delete' => $ad->published_at === null,
            'submitted_at' => $ad->submitted_at?->toIso8601String(),
        ];
    }

    /**
     * @param  iterable<AdMedia>|null  $items
     * @return list<array<string, mixed>>
     */
    private function files(?iterable $items): array
    {
        $files = [];

        foreach ($items ?? [] as $item) {
            $files[] = ['id' => $item->id, 'upload_id' => $item->media_upload_id, 'kind' => $item->kind, 'url' => $item->path === null ? $item->link : Storage::disk('media')->url($item->path)];
        }

        return $files;
    }
}
