<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Time\BusinessTime;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Events\AdApproved;
use Modules\Ads\Events\AdRejected;
use Modules\Ads\Models\Ad;
use Modules\Ads\Notifications\AdApprovedNotification;
use Modules\Ads\Notifications\AdRejectedNotification;
use Modules\Ads\Notifications\AdRevisionApprovedNotification;
use Modules\Ads\Notifications\AdRevisionRejectedNotification;
use Modules\Ads\Repositories\AdRepository;
use Modules\Audit\Actions\AuditLogger;
use Modules\Catalog\Repositories\CategoryRepository;
use Modules\Catalog\Services\CategoryPostingRules;
use Modules\Settings\Settings;
use Modules\Subscriptions\Services\SubscriptionService;

/**
 * What the Admin does in the review queue (E3-02): read the queue, approve and reject. Approving and rejecting act on
 * what is pending for the ad: the pending ad itself, or its one open revision (an edit or a replacement).
 * Every write is audited in its transaction; the owner mail and the event run after commit.
 */
class AdReviewService
{
    public const MAX_CORRECTIONS = 3;

    public function __construct(
        private AdRepository $ads,
        private CategoryRepository $categories,
        private CategoryPostingRules $posting,
        private AuditLogger $audit,
        private Settings $settings,
        private BusinessTime $time,
        private AdRevisionService $revisions,
        private MediaCleanupService $cleanup,
        private SubscriptionService $subscriptions,
    ) {}

    /**
     * @param  array<string, mixed>  $filters  `type`, `category_id`, `governorate_id`, `area_id`, `submitted_from`, `submitted_to` (Cairo dates)
     * @return LengthAwarePaginator<int, Ad>
     */
    public function queue(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = array_filter([
            'type' => $filters['type'] ?? null,
            'category_ids' => isset($filters['category_id']) ? $this->categoryWithDescendants((int) $filters['category_id']) : null,
            'governorate_id' => $filters['governorate_id'] ?? null,
            'area_id' => $filters['area_id'] ?? null,
            'from' => isset($filters['submitted_from']) ? $this->time->fromCairoDate($filters['submitted_from'])[0]->utc()->format('Y-m-d H:i:s') : null,
            'to' => isset($filters['submitted_to']) ? $this->time->fromCairoDate($filters['submitted_to'])[1]->utc()->format('Y-m-d H:i:s') : null,
        ], fn (mixed $value): bool => $value !== null);

        return $this->ads->paginateReviewQueue($query, $perPage);
    }

    /**
     * @param  array<string, mixed>  $filters  `status`, `category_id`, `area_id`, `user_id`
     * @return LengthAwarePaginator<int, Ad>
     */
    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->ads->paginateForAdmin(array_filter($filters, fn (mixed $value): bool => $value !== null), $perPage);
    }

    /**
     * @throws ApiException
     */
    public function show(int $adId): Ad
    {
        return $this->ads->findForAdmin($adId) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * Publishes a pending ad, or applies its open revision (see AdRevisionService). A pending ad: `published_at` is now, `expires_at` the end of the Cairo day the free duration later (D10), or for a paid ad the end of its subscription.
     * A pending ad in a category hidden after it was submitted is approved normally (D25).
     *
     * @throws ApiException 404 unknown ad; 409 `ads.invalid_state` when the ad is not pending; 409 `subscriptions.ended` when its subscription ended (D15)
     */
    public function approve(Admin $actor, int $adId): Ad
    {
        $outcome = DB::transaction(function () use ($actor, $adId): array {
            $ad = $this->lock($adId);

            if ($ad->status !== AdStatus::Pending) {
                return $this->approveRevision($actor, $ad);
            }

            $ad->status->assertCanMoveTo(AdStatus::Live);
            $this->posting->assertCanKeepAd($ad->category_id);

            $this->ads->update($ad, [
                'status' => AdStatus::Live,
                'published_at' => now(),
                'expires_at' => $this->expiryOf($ad),
                'rejection_reason' => null,
            ]);
            $this->audit->log('ad.approved', $ad, ['status' => AdStatus::Pending->value], ['status' => AdStatus::Live->value], actor: $actor);

            $ad->user->notify(new AdApprovedNotification($ad->id, $ad->title));
            AdApproved::dispatch($ad->id, $ad->user_id);

            return ['ad' => $ad, 'dropped' => []];
        });
        $this->cleanup->deleteIfUnreferenced($outcome['dropped']);

        return $this->show($outcome['ad']->id);
    }

    /**
     * A free ad lasts the free duration (D10). A paid ad has no duration of its own: it ends with its subscription, and
     * its first publication starts an `approved` purchase (Epic 4 D4, D6).
     */
    private function expiryOf(Ad $ad): CarbonInterface
    {
        if ($ad->subscription_id === null) {
            return $this->time->endOfDay($this->time->now()->addDays((int) $this->settings->get('free_ad_duration_days')))->utc();
        }

        $subscription = $this->subscriptions->startOnFirstPublication($this->subscriptions->lockForApproval($ad->subscription_id));

        return $subscription->ends_at;
    }

    /**
     * Approves the open revision of an ad that is not pending (edit or replacement). The ad keeps its status and dates;
     * a replacement answers with the new ad.
     *
     * @return array{ad: Ad, dropped: list<int>}
     *
     * @throws ApiException 409 `ads.invalid_state` when nothing is waiting for review
     */
    private function approveRevision(Admin $actor, Ad $ad): array
    {
        $revision = $this->ads->openRevisionForUpdate($ad) ?? throw new ApiException(ErrorCode::AdsInvalidState);
        $reviewed = $revision->type;
        $outcome = $this->revisions->approve($actor, $ad, $revision);
        $current = $outcome['ad'];

        $this->audit->log('ad.approved', $current, new: ['type' => $reviewed], actor: $actor);

        $ad->user->notify(new AdRevisionApprovedNotification($current->id, $current->title, $reviewed));
        AdApproved::dispatch($current->id, $current->user_id);

        return $outcome;
    }

    /**
     * Rejects a pending ad (it stops holding its slot, or its place in the subscription) or, when the ad is not pending, its open revision (the ad keeps
     * its slot and its live version).
     *
     * @throws ApiException 404 unknown ad; 409 `ads.invalid_state` when nothing is pending for the ad
     */
    public function reject(Admin $actor, int $adId, string $reason): Ad
    {
        DB::transaction(function () use ($actor, $adId, $reason): void {
            $ad = $this->lock($adId);
            $revision = null;
            $final = false;

            if ($ad->status === AdStatus::Pending) {
                $ad->status->assertCanMoveTo(AdStatus::Rejected);
                $this->ads->update($ad, ['status' => AdStatus::Rejected, 'rejection_reason' => $reason, 'subscription_position' => null]);
            } else {
                $revision = $this->ads->openRevisionForUpdate($ad) ?? throw new ApiException(ErrorCode::AdsInvalidState);
                $this->ads->updateRevision($revision, ['status' => 'rejected', 'reason' => $reason, 'decided_at' => now(), 'decided_by_admin_id' => $actor->id]);

                if ($revision->type === 'correction') {
                    $final = $this->recordRejectedCorrectionIsFinal($ad);
                }
            }

            $this->audit->log('ad.rejected', $ad, new: ['status' => $revision === null ? AdStatus::Rejected->value : $ad->status->value], reason: $reason, actor: $actor);

            $ad->user->notify($revision === null ? $this->rejectedNotification($ad, $reason) : new AdRevisionRejectedNotification($ad->id, $ad->title, $reason, $revision->type, $final));
            AdRejected::dispatch($ad->id, $ad->user_id, $reason, $revision?->id);
        });

        return $this->show($adId);
    }

    /**
     * A rejected paid ad says where its place went and how many are left (D29); call after the place was cleared.
     */
    private function rejectedNotification(Ad $ad, string $reason): AdRejectedNotification
    {
        if ($ad->subscription_id === null) {
            return new AdRejectedNotification($ad->id, $ad->title, $reason);
        }

        $subscription = $ad->subscription;

        return new AdRejectedNotification($ad->id, $ad->title, $reason, $subscription->name, $this->subscriptions->placesLeft($subscription));
    }

    /**
     * Counts one more rejected correction and returns whether it was the third, which makes the suspension final (D26).
     */
    private function recordRejectedCorrectionIsFinal(Ad $ad): bool
    {
        $count = $ad->correction_count + 1;
        $this->ads->update($ad, ['correction_count' => $count] + ($count >= self::MAX_CORRECTIONS ? ['suspension_mode' => 'final'] : []));

        return $count >= self::MAX_CORRECTIONS;
    }

    /**
     * @throws ApiException
     */
    private function lock(int $adId): Ad
    {
        return $this->ads->findForUpdate($adId) ?? throw new ApiException(ErrorCode::NotFound);
    }

    /**
     * @return list<int>
     */
    private function categoryWithDescendants(int $categoryId): array
    {
        $ids = [$categoryId];
        $level = [$categoryId];

        while ($level !== []) {
            $level = array_values(array_diff($this->categories->childIds($level), $ids));
            $ids = [...$ids, ...$level];
        }

        return $ids;
    }
}
