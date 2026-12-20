<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Time\BusinessTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Models\Ad;
use Modules\Ads\Repositories\AdLifecycleRepository;
use Modules\Ads\Repositories\AdRepository;
use Modules\Ads\Support\AdFieldValues;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Services\CategoryFieldValidator;
use Modules\Catalog\Services\CategoryPostingRules;
use Modules\Identity\Models\User;
use Modules\Settings\Services\HomePageService;
use Modules\Settings\Settings;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Services\SubscriptionService;

/**
 * What an owner does with an ad after it was posted (E3-05, E3-03): pause, resume, delete and renew. Every action locks
 * the ad row first, so two parallel presses cannot both pass the status check. Another user's ad is a 404.
 */
class AdLifecycleService
{
    public function __construct(
        private AdLifecycleRepository $lifecycle,
        private AdRepository $ads,
        private AllowanceService $allowance,
        private CategoryPostingRules $posting,
        private CategoryFieldValidator $fields,
        private AdInput $input,
        private Settings $settings,
        private BusinessTime $time,
        private SubscriptionService $subscriptions,
        private HomePlacementService $placements,
        private HomePageService $homePage,
    ) {}

    /**
     * Hides a live ad from visitors (D14). The clock keeps running and an open revision is untouched.
     *
     * @throws ApiException 404 not the owner's ad; 409 `ads.invalid_state` when the ad is not live; 422 when the category cannot keep ads
     */
    public function pause(User $user, int $adId): Ad
    {
        return $this->change($user, $adId, function (Ad $ad): void {
            if ($ad->status !== AdStatus::Live) {
                throw new ApiException(ErrorCode::AdsInvalidState);
            }

            $this->posting->assertCanKeepAd($ad->category_id);
            $this->ads->update($ad, ['status' => AdStatus::Paused]);
        });
    }

    /**
     * Shows a paused ad again. A hidden category does not block it (D25); an ad past its date is not resumed.
     *
     * @throws ApiException 404 not the owner's ad; 409 `ads.invalid_state` when the ad is not paused or its date passed
     */
    public function resume(User $user, int $adId): Ad
    {
        return $this->change($user, $adId, function (Ad $ad): void {
            if ($ad->status !== AdStatus::Paused || ($ad->expires_at !== null && $ad->expires_at->isPast())) {
                throw new ApiException(ErrorCode::AdsInvalidState);
            }

            $this->posting->assertCanKeepAd($ad->category_id);
            $this->ads->update($ad, ['status' => AdStatus::Live]);
        });
    }

    /**
     * Switches "show on home page" for a paid ad (D21). On needs a live ad, a running subscription and a free place;
     * off is always allowed and ends the ad's active home placement.
     *
     * @throws ApiException 404 not the owner's ad; 409 `ads.invalid_state` (not live, or a free ad), `subscriptions.ended`, `subscriptions.no_home_page_left`
     */
    public function setHomePage(User $user, int $adId, bool $show): Ad
    {
        $placementEnded = false;

        $ad = $this->change($user, $adId, function (Ad $ad) use ($user, $show, &$placementEnded): void {
            if ($show && ! $ad->show_on_home_page) {
                if ($ad->status !== AdStatus::Live || $ad->subscription_id === null) {
                    throw new ApiException(ErrorCode::AdsInvalidState);
                }

                $this->subscriptions->assertHomePageRoom($ad->subscription_id);
            }

            $this->ads->update($ad, ['show_on_home_page' => $show]);

            // Withdrawing the nomination ends an active home placement at once (Epic 8 D8).
            $placementEnded = ! $show && $this->placements->endForWithdrawnNomination($user, $ad);
        });

        $placementEnded && $this->homePage->forget();

        return $ad;
    }

    /**
     * Soft deletes an ad that was never approved (D15). Its slot is free at once, because a deleted ad holds none. The
     * purge removes it for good after one month.
     *
     * @throws ApiException 404 not the owner's ad; 409 `ads.delete_not_allowed` when the ad was ever approved
     */
    public function delete(User $user, int $adId): void
    {
        DB::transaction(function () use ($user, $adId): void {
            $ad = $this->lifecycle->findOwnedForUpdate($user->id, $adId) ?? throw new ApiException(ErrorCode::NotFound);

            if ($ad->published_at !== null) {
                throw new ApiException(ErrorCode::AdsDeleteNotAllowed);
            }

            $this->lifecycle->softDelete($ad);
        });
    }

    /**
     * Puts an expired ad live again without review and without a new slot (D12, D13). The checks run in this order:
     * status, renewal on, month reached, no open revision, category accepts new ads, content valid for the current form.
     *
     * @throws ApiException
     * @throws ValidationException
     */
    public function renew(User $user, int $adId): Ad
    {
        return $this->change($user, $adId, function (Ad $ad): void {
            if ($ad->status !== AdStatus::Expired) {
                throw new ApiException(ErrorCode::AdsInvalidState);
            }

            $renewableAt = $this->allowance->renewableAt($ad);

            if ($renewableAt === null) {
                throw new ApiException(ErrorCode::AdsRenewalDisabled);
            }

            if ($renewableAt->isFuture()) {
                throw new ApiException(ErrorCode::AdsRenewNotYet, ['renewable_at' => $renewableAt->toIso8601String()]);
            }

            if ($this->ads->openRevisionForUpdate($ad) !== null) {
                throw new ApiException(ErrorCode::AdsRevisionPending);
            }

            $category = $this->posting->assertCanReceiveNewAd($ad->category_id);
            $this->assertStillValid($ad, $category);

            $days = (int) $this->settings->get('free_ad_duration_days');
            $this->ads->update($ad, [
                'status' => AdStatus::Live,
                'published_at' => now(),
                'expires_at' => $this->time->endOfDay($this->time->now()->addDays($days))->utc(),
            ]);
        });
    }

    /**
     * Moves a free ad into one of the owner's subscriptions with no review (Epic 4 D24). Live, paused and expired ads
     * (approved content) and pending ads move; suspended, rejected and paid ads are 409 `ads.invalid_state`. The ad takes
     * the lowest free place (so its free slot is free at once: free slots count only free ads) after the unlocked
     * category check and the package media limits. A live or expired ad is published now, which starts an `approved`
     * purchase; a paused ad stays paused; a pending ad stays pending. `expires_at` follows the subscription's end. An
     * open revision is untouched. A paused ad placed in a purchase that has not started has no end yet: the start of the
     * purchase (`SubscriptionService::start`) gives it the subscription's end.
     *
     * @throws ApiException 404, 409 `ads.invalid_state`, `subscriptions.no_ads_left`, `subscriptions.not_started`, `subscriptions.ended`; 422 `catalog.category_not_postable`, `ads.needs_edit`
     */
    public function moveToSubscription(User $user, int $adId, int $subscriptionId): Ad
    {
        return $this->change($user, $adId, function (Ad $ad) use ($user, $subscriptionId): void {
            $movable = [AdStatus::Live, AdStatus::Paused, AdStatus::Expired, AdStatus::Pending];

            if (($ad->subscription_id !== null && $ad->stopped_at === null) || ! in_array($ad->status, $movable, true)) {
                throw new ApiException(ErrorCode::AdsInvalidState);
            }

            $category = $this->posting->assertCanReceiveAd($ad->category_id, $this->subscriptions->findForNewAd($user, $subscriptionId)->unlocked_category_ids);
            [$subscription, $position] = $this->subscriptions->claimPlace($user, $subscriptionId);
            $this->assertStillValid($ad, $category, $subscription->mediaCaps($position));

            $this->placeInSubscription($ad, $subscription, $position);
        });
    }

    /**
     * Puts an ad with approved content into a place of a locked subscription (D24; and the return of a stopped ad, D12).
     * A live or expired ad is published now, which starts an `approved` purchase; a paused or pending ad keeps its
     * status. The ad leaves the stopped state and its `needs_edit` list. The caller checked the content and the room.
     */
    public function placeInSubscription(Ad $ad, Subscription $subscription, int $position): void
    {
        $attributes = ['source' => 'subscription', 'subscription_id' => $subscription->id, 'subscription_position' => $position, 'stopped_at' => null, 'needs_edit' => null];

        if ($ad->status === AdStatus::Live || $ad->status === AdStatus::Expired) {
            $subscription = $this->subscriptions->startOnFirstPublication($subscription);
            $attributes += ['status' => AdStatus::Live, 'published_at' => now(), 'expires_at' => $subscription->ends_at];
        } elseif ($ad->status === AdStatus::Paused) {
            $attributes += ['expires_at' => $subscription->ends_at];
        }

        $this->ads->update($ad, $attributes);
    }

    /**
     * Locks the owner's ad, runs `$change` on it and returns the ad as the owner sees it.
     *
     * @param  callable(Ad): void  $change
     */
    private function change(User $user, int $adId, callable $change): Ad
    {
        return DB::transaction(function () use ($user, $adId, $change): Ad {
            $ad = $this->lifecycle->findOwnedForUpdate($user->id, $adId) ?? throw new ApiException(ErrorCode::NotFound);
            $change($ad);

            return $this->ads->loadOwnerView($ad->refresh());
        });
    }

    /**
     * Runs the stored content through the one ad validator against the category's current form (and, for a paid ad,
     * the media counts $caps of its place). Any failure is a 422 `ads.needs_edit` whose `errors.fields` marks what to fix.
     *
     * @param  array{images: int|null, videos: int|null}|null  $caps  the media counts of the paid ad's place
     *
     * @throws ApiException
     */
    public function assertStillValid(Ad $ad, Category $category, ?array $caps = null): void
    {
        $types = $this->fields->fieldTypes($category);
        $values = AdFieldValues::fromRows($ad->fieldValues, $types);
        $gallery = [];

        foreach ($ad->media as $item) {
            $reference = $item->path === null ? $item->link : $item->id;

            if ($item->category_field_id === null) {
                $gallery[] = $reference;
            } else {
                $values[$item->category_field_id][] = $reference;
            }
        }

        try {
            $this->input->validateFor($category, [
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
            ], $caps);
        } catch (ValidationException $exception) {
            throw new ApiException(ErrorCode::AdsNeedsEdit, ['fields' => $exception->errors()]);
        } catch (ApiException $exception) {
            if (! in_array($exception->errorCode, [ErrorCode::AdsContactRequired, ErrorCode::LocationsMustBeArea], true)) {
                throw $exception;
            }

            throw new ApiException(ErrorCode::AdsNeedsEdit, ['fields' => $exception->errors]);
        }
    }
}
