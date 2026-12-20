<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Arr;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Jobs\ReindexAds;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\AdRevision;
use Modules\Ads\Repositories\AdRepository;
use Modules\Ads\Repositories\MediaUploadRepository;
use Modules\Ads\Support\AdFieldValues;
use Modules\Ads\Support\AdMediaPlan;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryFieldValidator;
use Modules\Catalog\Services\CategoryPostingRules;

/**
 * Applies an approved revision (D19, D20). Call inside the approval transaction.
 *
 * An `edit` writes the common fields, the gallery and media, and the values of the fields in the ad's current form; it
 * never writes `category_id`, and values of fields no longer in the form are ignored (and left stored). A `replace`
 * creates a new ad in the same slot that inherits `published_at` and `expires_at` and soft-deletes the old one.
 */
class AdRevisionService
{
    private const ATTRIBUTES = ['title', 'description', 'price', 'area_id', 'phone', 'whatsapp', 'show_phone', 'show_whatsapp'];

    public function __construct(
        private AdRepository $ads,
        private MediaUploadRepository $uploadRows,
        private CategoryFieldValidator $fields,
        private CategoryPostingRules $posting,
    ) {}

    /**
     * @return array{ad: Ad, dropped: list<int>} the ad that is now current (the new one after a replacement) and the
     *                                           uploads it no longer uses, to delete after commit through the reference check
     *
     * @throws ApiException 409 `ads.invalid_state` when the ad or the revision cannot be applied; 422
     *                      `catalog.category_not_postable`, `media.invalid_upload`
     */
    public function approve(Admin $actor, Ad $ad, AdRevision $revision): array
    {
        $statuses = $revision->type === 'correction' ? [AdStatus::Suspended] : [AdStatus::Live, AdStatus::Paused, AdStatus::Expired];

        if (! in_array($ad->status, $statuses, true)) {
            throw new ApiException(ErrorCode::AdsInvalidState);
        }

        $outcome = match ($revision->type) {
            'edit' => $this->applyEdit($ad, $revision),
            'correction' => $this->applyCorrection($ad, $revision),
            'replace' => $this->applyReplacement($ad, $revision),
            default => throw new ApiException(ErrorCode::AdsInvalidState),
        };
        $this->ads->updateRevision($revision, ['status' => 'approved', 'decided_at' => now(), 'decided_by_admin_id' => $actor->id]);

        // The field values changed too, which the ad's own save may not reflect in the search index (Epic 7 D5).
        ReindexAds::dispatch(adIds: [$outcome['ad']->id]);

        return $outcome;
    }

    /**
     * @return array{ad: Ad, dropped: list<int>}
     */
    private function applyEdit(Ad $ad, AdRevision $revision): array
    {
        $category = $this->posting->assertCanKeepAd($ad->category_id);
        $payload = $revision->payload;
        $this->ads->update($ad, Arr::only($payload, self::ATTRIBUTES));

        return ['ad' => $ad, 'dropped' => $this->writeContent($ad, $category, $payload)];
    }

    /**
     * Applies the corrected content and lifts the suspension (D27).
     *
     * @return array{ad: Ad, dropped: list<int>}
     */
    private function applyCorrection(Ad $ad, AdRevision $revision): array
    {
        $outcome = $this->applyEdit($ad, $revision);
        $lifted = $ad->suspensionLifted();
        $ad->status->assertCanMoveTo($lifted['status']);
        $this->ads->update($ad, $lifted);

        return $outcome;
    }

    /**
     * @return array{ad: Ad, dropped: list<int>}
     */
    private function applyReplacement(Ad $ad, AdRevision $revision): array
    {
        $payload = $revision->payload;
        $category = $this->posting->assertCanReceiveAd((int) $payload['category_id'], $ad->unlockedCategoryIds());
        $hasExpired = $ad->status === AdStatus::Expired || ($ad->expires_at !== null && $ad->expires_at->isPast());

        $position = $ad->subscription_position;
        $this->ads->update($ad, ['subscription_position' => null]);
        $new = $this->ads->create(Arr::only($payload, self::ATTRIBUTES) + [
            'user_id' => $ad->user_id,
            'category_id' => $category->id,
            'source' => $ad->source,
            'subscription_id' => $ad->subscription_id,
            'subscription_position' => $position,
            'status' => $hasExpired ? AdStatus::Expired : $ad->status,
            'published_at' => $ad->published_at,
            'expires_at' => $ad->expires_at,
            'submitted_at' => $revision->submitted_at,
            'queue_first_entered_at' => $ad->queue_first_entered_at, // a replacement never takes first place again (Epic 8 D16)
        ]);
        $this->writeContent($new, $category, $payload);
        $this->ads->update($ad, ['replaced_by_id' => $new->id]);
        $this->ads->delete($ad);

        return ['ad' => $new, 'dropped' => []];
    }

    /**
     * Writes the field values and the media of the payload for the fields in the category's current form.
     *
     * @param  array<string, mixed>  $payload
     * @return list<int> uploads the ad no longer uses (already released from it)
     *
     * @throws ApiException
     */
    private function writeContent(Ad $ad, Category $category, array $payload): array
    {
        if (! array_key_exists('gallery', $payload)) {
            return [];
        }

        $types = $this->fields->fieldTypes($category);
        $values = array_intersect_key((array) ($payload['values'] ?? []), $types);
        $plan = AdMediaPlan::of(['gallery' => $payload['gallery'], 'values' => $values], $types);
        $uploads = $this->uploadRows->findMany(array_keys($plan['uploads']))->keyBy('id');

        if (count(array_diff(array_keys($plan['uploads']), $uploads->modelKeys())) > 0) {
            throw new ApiException(ErrorCode::MediaInvalidUpload, ['uploads' => array_fill_keys(array_diff(array_keys($plan['uploads']), $uploads->modelKeys()), 'missing')]);
        }

        $this->ads->replaceFieldValues($ad, array_keys($types), AdFieldValues::toRows($types, $values));
        $removed = $this->ads->replaceMedia($ad, $plan['slots'], array_map(fn (array $row): array => AdMediaPlan::mediaRow($row, $uploads), $plan['rows']));
        $this->uploadRows->markAttached(array_keys($plan['uploads']), $ad->id, null);

        $dropped = array_values(array_diff($removed, array_keys($plan['uploads'])));
        $this->uploadRows->releaseFromAd($dropped);

        return $dropped;
    }
}
