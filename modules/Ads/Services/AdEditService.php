<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Enums\SuspensionMode;
use Modules\Ads\Models\Ad;
use Modules\Ads\Models\MediaUpload;
use Modules\Ads\Repositories\AdRepository;
use Modules\Ads\Repositories\MediaUploadRepository;
use Modules\Ads\Support\AdFieldValues;
use Modules\Ads\Support\AdMediaPlan;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryFieldValidator;
use Modules\Catalog\Services\CategoryPostingRules;
use Modules\Identity\Models\User;
use Modules\Subscriptions\Services\SubscriptionService;

/**
 * What an owner does to an ad they already submitted (E3-04, E3-06): edit it, replace it, resubmit it. All paths use
 * the `AdInput` validator.
 *
 * - A never-approved ad (pending, or rejected) is changed in place; a rejected one takes a free slot again (D21), a\n *   rejected paid ad takes a place in its own subscription instead, or, with s_free, a free slot (Epic 4 D29, D31).
 * - A published ad (live, paused, expired) keeps its approved version: the change waits in one open `edit` or
 *   `replace` revision, and a new one supersedes it (D17, D18, D20). The payload is `AdInput::validateFor` output
 *   (title, description, price, area_id, phone, whatsapp, show_phone, show_whatsapp, values, gallery), plus
 *   `category_id` for a replacement. Media ids in it are `media_uploads` ids: one already used by this ad (or by the
 *   open revision) is kept, any other is a new upload that is verified.
 */
class AdEditService
{
    public function __construct(
        private AdRepository $ads,
        private MediaUploadRepository $uploadRows,
        private AdInput $input,
        private AllowanceService $allowance,
        private CategoryPostingRules $posting,
        private CategoryFieldValidator $fields,
        private MediaUploadService $uploads,
        private MediaCleanupService $cleanup,
        private SubscriptionService $subscriptions,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     * @throws ApiException 404 not your ad; 409 `ads.invalid_state`, `ads.no_free_slot`, `ads.free_resubmit_not_allowed`,
     *                      `subscriptions.ended`, `subscriptions.no_ads_left`
     */
    public function edit(User $user, int $adId, array $input): Ad
    {
        $ad = $this->owned($user, $adId);
        $this->assertCanEdit($ad);
        $asFree = (bool) ($input['as_free'] ?? false);
        $category = $this->posting->assertCanKeepAd($ad->category_id);
        $caps = $this->capsOfResubmit($user, $ad, $asFree);
        [$clean, $plan, $all] = $this->prepare($user, $ad, $category, $input, $caps);

        $dropped = DB::transaction(function () use ($user, $ad, $category, $clean, $plan, $all, $asFree, $caps, $input): array {
            $locked = $this->lock($user, $ad->id);
            $this->assertCanEdit($locked);
            $this->posting->assertCanKeepAd($category->id);

            if ($locked->published_at !== null) {
                $this->submitRevision($locked, $locked->status === AdStatus::Suspended ? 'correction' : 'edit', $clean, $all);

                return [];
            }

            return $this->changeInPlace($user, $locked, $category, $clean, $plan, $all, $asFree, $caps, $input);
        });
        $this->cleanup->deleteIfUnreferenced($dropped);

        return $this->ads->loadOwnerView($this->owned($user, $adId));
    }

    /**
     * Sends a replacement of a published ad (a new ad in the same slot, possibly in another category) to review.
     *
     * @param  array<string, mixed>  $input  `category_id` of the new ad and the ad content
     *
     * @throws ValidationException
     * @throws ApiException
     */
    public function replace(User $user, int $adId, array $input): Ad
    {
        $ad = $this->owned($user, $adId);
        $this->assertIsPublished($ad);
        $unlocked = $ad->unlockedCategoryIds();
        $category = $this->posting->assertCanReceiveAd((int) $input['category_id'], $unlocked);
        [$clean, , $all] = $this->prepare($user, $ad, $category, $input, $ad->mediaCaps());

        DB::transaction(function () use ($user, $ad, $category, $clean, $all, $unlocked): void {
            $locked = $this->lock($user, $ad->id);
            $this->assertIsPublished($locked);
            $this->posting->assertCanReceiveAd($category->id, $unlocked);
            $this->submitRevision($locked, 'replace', ['category_id' => $category->id] + $clean, $all);
        });

        return $this->ads->loadOwnerView($this->owned($user, $adId));
    }

    /**
     * What the owner sees on a rejected paid ad before choosing the free resubmit (D29, D31), read without locks;
     * null for any other ad. `blocked_by` is the first of `subscription_has_room`, `category_restricted`,
     * `no_free_slot`.
     *
     * @return array{allowed: bool, blocked_by: string|null, category_restricted: bool, free_slots_available: int}|null
     */
    public function freeResubmit(Ad $ad): ?array
    {
        if ($ad->status !== AdStatus::Rejected || $ad->subscription_id === null) {
            return null;
        }

        $restricted = $this->posting->isRestrictedForFree($ad->category);
        $freeSlots = $this->allowance->summary($ad->user)['free'];
        $blockedBy = match (true) {
            $this->subscriptions->hasRoomForAd($ad->subscription) => 'subscription_has_room',
            $restricted => 'category_restricted',
            $freeSlots < 1 => 'no_free_slot',
            default => null,
        };

        return ['allowed' => $blockedBy === null, 'blocked_by' => $blockedBy, 'category_restricted' => $restricted, 'free_slots_available' => $freeSlots];
    }

    /**
     * The media counts a rejected ad is checked against: free limits (null) for a free ad or `as_free`, the limits of
     * the place the ad would get for a paid one. Refuses early, before the content is read, a paid resubmit to a
     * subscription that has ended or is full, and `as_free` while the subscription still has room.
     *
     * @return array{images: int|null, videos: int|null}|null
     *
     * @throws ApiException
     */
    private function capsOfResubmit(User $user, Ad $ad, bool $asFree): ?array
    {
        $isPaidRejected = $ad->status === AdStatus::Rejected && $ad->subscription_id !== null;

        if ($asFree) {
            if (! $isPaidRejected || $this->subscriptions->hasRoomForAd($ad->subscription)) {
                throw new ApiException(ErrorCode::AdsFreeResubmitNotAllowed);
            }

            return null;
        }

        if (! $isPaidRejected) {
            return $ad->mediaCaps();
        }

        $subscription = $this->subscriptions->findForNewAd($user, $ad->subscription_id);
        $position = $this->subscriptions->nextPosition($subscription) ?? throw new ApiException(ErrorCode::SubscriptionsNoAdsLeft);

        return $subscription->mediaCaps($position);
    }

    /**
     * What a rejected ad takes to go back to review, and the columns that follow from it. Free ad: a free slot. Paid
     * ad: the lowest place of its own subscription. `as_free` on a paid ad: the ad becomes free (no subscription, no
     * place), is refused in a restricted category (D30) and takes a free slot. Call inside the write transaction.
     *
     * @param  array{images: int|null, videos: int|null}|null  $caps
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ApiException
     * @throws ValidationException
     */
    private function claimResubmitPlace(User $user, Ad $ad, Category $category, bool $asFree, ?array $caps, array $input): array
    {
        if ($ad->subscription_id === null) {
            $this->allowance->takeSlot($user);

            return [];
        }

        if ($asFree) {
            if ($this->subscriptions->hasRoomForAd($this->subscriptions->lock($ad->subscription_id))) {
                throw new ApiException(ErrorCode::AdsFreeResubmitNotAllowed);
            }

            $this->posting->assertCanReceiveAd($category->id);
            $this->allowance->takeSlot($user);

            return ['source' => 'free', 'subscription_id' => null, 'subscription_position' => null];
        }

        [$subscription, $position] = $this->subscriptions->claimPlace($user, $ad->subscription_id);

        if ($subscription->mediaCaps($position) !== $caps) {
            $this->input->validateFor($category, $input, $subscription->mediaCaps($position));
        }

        return ['subscription_position' => $position];
    }

    /**
     * @throws ApiException
     */
    private function owned(User $user, int $adId): Ad
    {
        return $this->ads->findOwned($user->id, $adId) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * @throws ApiException
     */
    private function lock(User $user, int $adId): Ad
    {
        $ad = $this->ads->findForUpdate($adId);

        return $ad !== null && $ad->user_id === $user->id ? $ad : throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * A pending ad, a rejected ad that was never approved, a published ad (D18, D21), or an ad suspended with
     * "correction allowed" (D26; the change is a `correction` revision). A final suspension refuses.
     *
     * @throws ApiException
     */
    private function assertCanEdit(Ad $ad): void
    {
        if ($ad->status === AdStatus::Suspended) {
            if ($ad->suspension_mode !== SuspensionMode::Correction->value) {
                throw new ApiException(ErrorCode::AdsInvalidState);
            }

            return;
        }

        $neverApproved = $ad->published_at === null && in_array($ad->status, [AdStatus::Pending, AdStatus::Rejected], true);

        if (! $neverApproved) {
            $this->assertIsPublished($ad);
        }
    }

    /**
     * @throws ApiException
     */
    private function assertIsPublished(Ad $ad): void
    {
        if (! in_array($ad->status, [AdStatus::Live, AdStatus::Paused, AdStatus::Expired], true)) {
            throw new ApiException(ErrorCode::AdsInvalidState);
        }
    }

    /**
     * Validates the content against the category and the uploads against their owner and the ad.
     *
     * @param  array<string, mixed>  $input
     * @param  array{images: int|null, videos: int|null}|null  $caps
     * @return array{0: array<string, mixed>, 1: array{rows: list<array{field: int|null, upload: int|null, link: string|null, position: int}>, uploads: array<int, int|null>, slots: list<int|null>}, 2: Collection<int, MediaUpload>}
     *
     * @throws ValidationException
     * @throws ApiException
     */
    private function prepare(User $user, Ad $ad, Category $category, array $input, ?array $caps): array
    {
        $clean = $this->input->validateFor($category, $input, $caps);
        $plan = AdMediaPlan::of($clean, $this->fields->fieldTypes($category));
        $found = $this->uploadRows->findMany(array_keys($plan['uploads']))->keyBy('id');
        $openRevisionId = $ad->openRevision?->id;
        $reusable = $found->filter(fn (MediaUpload $upload): bool => $upload->user_id === $user->id
            && ($upload->ad_id === $ad->id || ($openRevisionId !== null && $upload->ad_revision_id === $openRevisionId)));
        $fresh = $this->uploads->verify($user, $category, array_values(array_diff(array_keys($plan['uploads']), $reusable->modelKeys())));
        $all = $reusable->concat($fresh)->keyBy('id');
        $wrong = [];

        foreach ($plan['uploads'] as $uploadId => $fieldId) {
            if ($all->get($uploadId)?->category_field_id !== $fieldId) {
                $wrong[$uploadId] = 'wrong_format';
            }
        }

        if ($wrong !== []) {
            throw new ApiException(ErrorCode::MediaInvalidUpload, ['uploads' => $wrong]);
        }

        return [$clean, $plan, $all];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  Collection<int, MediaUpload>  $all
     */
    private function submitRevision(Ad $ad, string $type, array $payload, Collection $all): void
    {
        $open = $this->ads->openRevisionForUpdate($ad);

        if ($open !== null) {
            $this->ads->updateRevision($open, ['status' => 'superseded', 'decided_at' => now()]);
        }

        $revision = $this->ads->createRevision($ad, [
            'type' => $type,
            'status' => 'open',
            'payload' => $payload,
            'category_id' => $ad->category_id,
            'submitted_at' => now(),
        ]);
        $this->uploads->attach($all->filter(fn (MediaUpload $upload): bool => $upload->ad_id !== $ad->id)->values(), adRevisionId: $revision->id);
    }

    /**
     * @param  array<string, mixed>  $clean
     * @param  array{rows: list<array{field: int|null, upload: int|null, link: string|null, position: int}>, uploads: array<int, int|null>, slots: list<int|null>}  $plan
     * @param  Collection<int, MediaUpload>  $all
     * @param  array{images: int|null, videos: int|null}|null  $caps
     * @param  array<string, mixed>  $input
     * @return list<int> uploads the ad no longer uses
     */
    private function changeInPlace(User $user, Ad $ad, Category $category, array $clean, array $plan, Collection $all, bool $asFree, ?array $caps, array $input): array
    {
        $attributes = array_diff_key($clean, ['values' => 1, 'gallery' => 1]);

        if ($ad->status === AdStatus::Rejected) {
            $ad->status->assertCanMoveTo(AdStatus::Pending);
            $attributes += ['status' => AdStatus::Pending, 'submitted_at' => now()] + $this->claimResubmitPlace($user, $ad, $category, $asFree, $caps, $input);
        }

        $types = $this->fields->fieldTypes($category);
        $this->ads->update($ad, $attributes);
        $this->ads->replaceFieldValues($ad, array_keys($types), AdFieldValues::toRows($types, $clean['values']));
        $removed = $this->ads->replaceMedia($ad, $plan['slots'], array_map(fn (array $row): array => AdMediaPlan::mediaRow($row, $all), $plan['rows']));
        $this->uploads->attach($all->filter(fn (MediaUpload $upload): bool => $upload->ad_id !== $ad->id)->values(), $ad->id);

        $dropped = array_values(array_diff($removed, array_keys($plan['uploads'])));
        $this->uploadRows->releaseFromAd($dropped);

        return $dropped;
    }
}
