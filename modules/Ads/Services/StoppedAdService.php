<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Time\BusinessTime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Ads\Models\Ad;
use Modules\Ads\Repositories\AdRepository;
use Modules\Catalog\Services\CategoryPostingRules;
use Modules\Identity\Models\User;
use Modules\Notification\Services\ReminderService;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Notifications\SubscriptionAdsNotification;
use Modules\Subscriptions\Services\SubscriptionService;

/**
 * The ads a subscription's end stopped (E4-09): the grace period (7 days, a reminder on day 5, a soft delete after), the
 * return after a new grant, and the 2-day choice window when they do not fit. A stopped ad has `stopped_at` set; its
 * own clock starts there and never restarts. Order everywhere: first publication (a never published ad: its
 * submission), then id (D12). Call every method that writes inside a transaction.
 */
class StoppedAdService
{
    /** An ad is deleted this many days after it stopped (D11). */
    public const GRACE_DAYS = 7;

    /** The reminder goes out on this day after it stopped (D19). */
    public const GRACE_REMINDER_DAY = 5;

    /** The owner has this many days to choose which ads come back (D18). */
    public const CHOICE_DAYS = 2;

    public function __construct(
        private AdRepository $ads,
        private SubscriptionService $subscriptions,
        private AdLifecycleService $lifecycle,
        private CategoryPostingRules $posting,
        private ReminderService $reminders,
        private BusinessTime $time,
    ) {}

    /**
     * Brings the owner's stopped ads into a new subscription, oldest first, each as a publication with no review (D12).
     * An ad that fails the checks stays stopped with a `needs_edit` list and takes no place (D13). When the ads that
     * pass do not fit, nothing moves: a choice window opens (D18). A gift that has not started takes nothing yet.
     */
    public function returnAfterGrant(Subscription $subscription): void
    {
        $subscription = $this->subscriptions->lock($subscription->id);

        if ($subscription->starts_at?->isFuture()) {
            return;
        }

        $free = $this->subscriptions->freePositions($subscription);
        $room = count($free);
        $valid = [];

        foreach ($this->ads->stoppedOfUserForUpdate($subscription->user_id) as $ad) {
            $position = $free[0] ?? null;
            if ($this->passes($ad, $subscription, $position)) {
                $valid[] = [$ad, $position];
                array_shift($free);
            }
        }

        if (count($valid) > $room) {
            $this->openChoice($subscription, count($valid), $room);

            return;
        }

        foreach ($valid as [$ad, $position]) {
            $this->lifecycle->placeInSubscription($ad, $subscription, $position);
        }

        $this->tellReturned($subscription, count($valid));
    }

    /**
     * The owner's choice (D18): the chosen ads come back, every other ad that passed the checks is soft deleted, the
     * window closes.
     *
     * @param  list<int>  $adIds
     * @return array{kept: int, removed: int}
     *
     * @throws ApiException 404 not your subscription; 409 `ads.invalid_state` no window is open
     * @throws ValidationException an id is not a stopped ad of yours, or there are more than the places
     */
    public function choose(User $user, int $subscriptionId, array $adIds): array
    {
        return DB::transaction(function () use ($user, $subscriptionId, $adIds): array {
            $subscription = $this->subscriptions->lock($subscriptionId);

            if ($subscription->user_id !== $user->id) {
                throw new ApiException(ErrorCode::NotFound);
            }

            if ($subscription->choice_ends_at === null) {
                throw new ApiException(ErrorCode::AdsInvalidState);
            }

            $candidates = $this->candidates($subscription);

            if (array_diff($adIds, $candidates->modelKeys()) !== [] || count($adIds) > $this->subscriptions->placesLeft($subscription)) {
                throw ValidationException::withMessages(['ad_ids' => [__('validation.in', ['attribute' => 'ad ids'])]]);
            }

            $result = $this->settle($subscription, $candidates, $adIds);
            $this->tellReturned($subscription, $result['kept']);

            return $result;
        });
    }

    /**
     * The window ran out and nothing was chosen: the oldest ads that fit come back, the rest are soft deleted (D18).
     */
    public function applyAutomaticChoice(Subscription $subscription): void
    {
        $result = $this->settle($subscription, $this->candidates($subscription), null);
        $subscription->user->notify(new SubscriptionAdsNotification('ads_choice_applied', ['package' => $subscription->name, 'kept' => $result['kept'], 'removed' => $result['removed']]));
    }

    /**
     * The 24-hour and 6-hour warnings of an open window, each sent once (D18).
     */
    public function warnAboutChoice(Subscription $subscription): void
    {
        foreach ([24 => 'ads_choice_24h', 6 => 'ads_choice_6h'] as $hours => $event) {
            if ($subscription->choice_ends_at->copy()->subHours($hours)->lte(now())) {
                $this->reminders->sendOnce($subscription, "choice_{$hours}h", new SubscriptionAdsNotification($event, $this->choiceParams($subscription, $this->candidates($subscription)->count())), $subscription->user);
            }
        }
    }

    /**
     * Soft deletes every stopped ad whose 7 days are over and tells each owner how many (D11). Nothing is deleted for an
     * owner whose choice window is open.
     */
    public function deleteAfterGrace(): int
    {
        $blocked = $this->subscriptions->withOpenChoice()->pluck('user_id')->all();
        $due = $this->ads->stoppedSinceForUpdate(now()->subDays(self::GRACE_DAYS))->reject(fn (Ad $ad): bool => in_array($ad->user_id, $blocked, true));

        foreach ($due as $ad) {
            $this->ads->delete($ad);
        }

        foreach ($due->groupBy('user_id') as $ads) {
            $ads->first()->user->notify(new SubscriptionAdsNotification('ads_deleted_after_grace', ['count' => $ads->count(), 'days' => self::GRACE_DAYS]));
        }

        return $due->count();
    }

    /**
     * One reminder per ended subscription once its ads are 5 days into the grace period (D19).
     */
    public function remindAboutGrace(): int
    {
        $sent = 0;

        foreach ($this->ads->stoppedSinceForUpdate(now()->subDays(self::GRACE_REMINDER_DAY))->groupBy('subscription_id') as $ads) {
            $subscription = $ads->first()->subscription;
            $params = ['count' => $ads->count(), 'days' => self::GRACE_DAYS - self::GRACE_REMINDER_DAY];
            $sent += (int) $this->reminders->sendOnce($subscription, 'grace_5d', new SubscriptionAdsNotification('ads_grace_reminder', $params), $subscription->user);
        }

        return $sent;
    }

    /**
     * Places the selected ads oldest first while there is room, marks the ones that fail, soft deletes the rest and
     * closes the window.
     *
     * @param  Collection<int, Ad>  $candidates
     * @param  list<int>|null  $chosenIds  null selects every candidate (the automatic pick)
     * @return array{kept: int, removed: int}
     */
    private function settle(Subscription $subscription, Collection $candidates, ?array $chosenIds): array
    {
        $kept = 0;

        foreach ($candidates->filter(fn (Ad $ad): bool => $chosenIds === null || in_array($ad->id, $chosenIds, true)) as $ad) {
            $position = $this->subscriptions->nextPosition($subscription);

            if ($position === null) {
                break;
            }

            if ($this->passes($ad, $subscription, $position)) {
                $this->lifecycle->placeInSubscription($ad, $subscription, $position);
                $kept++;
            }
        }

        $removed = $candidates->filter(fn (Ad $ad): bool => $ad->stopped_at !== null && $ad->needs_edit === null);

        foreach ($removed as $ad) {
            $this->ads->delete($ad);
        }

        $this->subscriptions->closeChoice($subscription);

        return ['kept' => $kept, 'removed' => $removed->count()];
    }

    /**
     * The stopped ads that passed the checks when the window opened, oldest first.
     *
     * @return Collection<int, Ad>
     */
    private function candidates(Subscription $subscription): Collection
    {
        return $this->ads->stoppedOfUserForUpdate($subscription->user_id)->filter(fn (Ad $ad): bool => $ad->needs_edit === null)->values();
    }

    private function openChoice(Subscription $subscription, int $count, int $places): void
    {
        $subscription = $this->subscriptions->openChoice($subscription, now()->addDays(self::CHOICE_DAYS));
        $this->reminders->sendOnce($subscription, 'choice_open', new SubscriptionAdsNotification('ads_choice_open', $this->choiceParams($subscription, $count, $places)), $subscription->user);
    }

    /**
     * @return array<string, mixed>
     */
    private function choiceParams(Subscription $subscription, int $count, ?int $places = null): array
    {
        return [
            'package' => $subscription->name,
            'count' => $count,
            'places' => $places ?? $this->subscriptions->placesLeft($subscription),
            'ends' => $this->time->local($subscription->choice_ends_at)->format('Y-m-d H:i'),
        ];
    }

    private function tellReturned(Subscription $subscription, int $count): void
    {
        if ($count > 0) {
            $subscription->user->notify(new SubscriptionAdsNotification('ads_returned', ['package' => $subscription->name, 'count' => $count, 'left' => $this->subscriptions->placesLeft($subscription)]));
        }
    }

    /**
     * Stores the ad's `needs_edit` list for a place and says whether the ad passed.
     */
    private function passes(Ad $ad, Subscription $subscription, ?int $position): bool
    {
        $problems = $this->problems($ad, $subscription, $position);
        $this->ads->update($ad, ['needs_edit' => $problems]);

        return $problems === null;
    }

    /**
     * The fields that keep a stopped ad from taking a place (D13): its category is not postable or not unlocked by the
     * subscription, or its content no longer fits the form or the media limits of that place. Null when it passes.
     *
     * @return array<string, mixed>|null
     */
    private function problems(Ad $ad, Subscription $subscription, ?int $position): ?array
    {
        try {
            $category = $this->posting->assertCanReceiveAd($ad->category_id, $subscription->unlocked_category_ids);
            $this->lifecycle->assertStillValid($ad, $category, $position === null ? null : $subscription->mediaCaps($position));
        } catch (ValidationException $exception) {
            return $exception->errors();
        } catch (ApiException $exception) {
            return $exception->errors['fields'] ?? ['category_id' => [$exception->errorCode->value]];
        }

        return null;
    }
}
