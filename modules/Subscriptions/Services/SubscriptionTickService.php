<?php

namespace Modules\Subscriptions\Services;

use App\Support\Time\BusinessTime;
use Illuminate\Support\Facades\DB;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Events\AdExpired;
use Modules\Ads\Repositories\AdRepository;
use Modules\Ads\Services\StoppedAdService;
use Modules\Notification\Services\ReminderService;
use Modules\Subscriptions\Enums\SubscriptionSource;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Notifications\SubscriptionEndedNotification;
use Modules\Subscriptions\Notifications\SubscriptionEndingNotification;
use Modules\Subscriptions\Repositories\SubscriptionRepository;

/**
 * The hourly `subscriptions:tick` (D25): starts, ending reminders, ends. Every step reads the clock and the stored
 * state only, so a second run, or a run after a missed hour, finds nothing left to do. Each subscription runs in its
 * own transaction with its row locked. After them: the choice windows (warnings, then the automatic pick), the soft delete after day 7 and the day-5 reminder for the ads an ended subscription stopped (E4-09).
 */
class SubscriptionTickService
{
    /** Reminders go out this many days before the end (D7). */
    public const REMINDER_DAYS = [7, 1];

    /** A purchase nobody published an ad for starts on this day after the grant (D4). */
    public const AUTO_START_DAY = 8;

    /**
     * A purchase granted before the start of the Cairo day this many days back has reached day 8 (the grant day is day 1).
     */
    private const GRANTED_BEFORE_OFFSET_DAYS = self::AUTO_START_DAY - 2;

    public function __construct(
        private SubscriptionRepository $subscriptions,
        private AdRepository $ads,
        private SubscriptionService $service,
        private ReminderService $reminders,
        private BusinessTime $time,
        private StoppedAdService $stopped,
    ) {}

    /**
     * @return array{started: int, reminded: int, ended: int, chosen: int, deleted: int, graced: int}
     */
    public function run(): array
    {
        return [
            'started' => $this->start(),
            'reminded' => $this->remind(),
            'ended' => $this->end(),
            'chosen' => $this->closeChoices(),
            'deleted' => DB::transaction(fn (): int => $this->stopped->deleteAfterGrace()),
            'graced' => DB::transaction(fn (): int => $this->stopped->remindAboutGrace()),
        ];
    }

    /**
     * A purchase starts at 00:00 Cairo on day 8 after the grant (the grant day is day 1); a gift on its start date.
     * Both go through `SubscriptionService::start`, which sends the "started" notification.
     */
    private function start(): int
    {
        $grantedBefore = $this->time->startOfDay(now())->subDays(self::GRANTED_BEFORE_OFFSET_DAYS)->utc();
        $started = 0;

        foreach ($this->subscriptions->idsDueToStart(now(), $grantedBefore) as $id) {
            $started += (int) DB::transaction(function () use ($id): bool {
                $subscription = $this->subscriptions->findForUpdate($id);

                if ($subscription === null || $subscription->status !== SubscriptionStatus::Approved) {
                    return false;
                }

                $startsAt = $subscription->source === SubscriptionSource::AdminGift
                    ? $subscription->starts_at
                    : $this->time->startOfDay($subscription->created_at)->addDays(self::AUTO_START_DAY - 1);

                if ($startsAt === null || $startsAt->isFuture()) {
                    return false;
                }

                $this->service->start($subscription, $startsAt);

                if ($subscription->source === SubscriptionSource::AdminGift) {
                    $this->stopped->returnAfterGrant($subscription);
                }

                return true;
            });
        }

        return $started;
    }

    /**
     * The 7-day and 1-day reminders, once each through `ReminderService`. A milestone that fell before the subscription
     * started (a 3-day gift has no 7-day mark) is skipped.
     */
    private function remind(): int
    {
        $sent = 0;

        foreach ($this->subscriptions->idsEndingBetween(now(), now()->addDays(max(self::REMINDER_DAYS))) as $id) {
            $subscription = $this->subscriptions->find($id);

            foreach (self::REMINDER_DAYS as $days) {
                if ($subscription === null || $subscription->ends_at->copy()->subDays($days)->isFuture() || $subscription->ends_at->copy()->subDays($days)->lt($subscription->starts_at)) {
                    continue;
                }

                $sent += (int) $this->reminders->sendOnce($subscription, "ending_{$days}d", new SubscriptionEndingNotification($subscription->name, $subscription->endsOn() ?? '', $days), $subscription->user);
            }
        }

        return $sent;
    }

    /**
     * The subscription becomes `ended`; its published ads become `expired` with `stopped_at` (D14). Pending ads keep their status and
     * get `stopped_at` (the start of their grace period): the review queue and approval refuse them (D15). Paused and live ads stop; a suspended ad
     * already carries the subscription's end as its `expires_at`, so lifting the suspension returns it as expired.
     */
    private function end(): int
    {
        $ended = 0;

        foreach ($this->subscriptions->idsDueToEnd(now()) as $id) {
            $ended += (int) DB::transaction(function () use ($id): bool {
                $subscription = $this->subscriptions->findForUpdate($id);

                if ($subscription === null || $subscription->status !== SubscriptionStatus::Active || $subscription->ends_at === null || $subscription->ends_at->isFuture()) {
                    return false;
                }

                $this->subscriptions->update($subscription, ['status' => SubscriptionStatus::Ended]);
                $this->stopAds($subscription);
                $subscription->user->notify(new SubscriptionEndedNotification($subscription->name));

                return true;
            });
        }

        return $ended;
    }

    /**
     * Applies the automatic pick of every window that ran out and warns the owners of the ones still open (D18).
     */
    private function closeChoices(): int
    {
        $closed = 0;

        foreach ($this->service->withOpenChoice() as $candidate) {
            $closed += (int) DB::transaction(function () use ($candidate): bool {
                $subscription = $this->subscriptions->findForUpdate($candidate->id);

                if ($subscription === null || $subscription->choice_ends_at === null) {
                    return false;
                }

                if ($subscription->choice_ends_at->isFuture()) {
                    $this->stopped->warnAboutChoice($subscription);

                    return false;
                }

                $this->stopped->applyAutomaticChoice($subscription);

                return true;
            });
        }

        return $closed;
    }

    private function stopAds(Subscription $subscription): void
    {
        foreach ($this->ads->publishedInSubscriptionForUpdate($subscription->id) as $ad) {
            $ad->status->assertCanMoveTo(AdStatus::Expired);
            $this->ads->update($ad, ['status' => AdStatus::Expired, 'stopped_at' => now()]);
            AdExpired::dispatch($ad->id, $ad->user_id);
        }

        foreach ($this->ads->pendingInSubscriptionForUpdate($subscription->id) as $ad) {
            $this->ads->update($ad, ['stopped_at' => now()]);
        }
    }
}
