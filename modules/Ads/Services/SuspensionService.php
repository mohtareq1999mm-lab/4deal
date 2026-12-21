<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Admin;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Enums\SuspensionMode;
use Modules\Ads\Events\AdReinstated;
use Modules\Ads\Events\AdSuspended;
use Modules\Ads\Models\Ad;
use Modules\Ads\Notifications\AdReinstatedNotification;
use Modules\Ads\Notifications\AdSuspendedNotification;
use Modules\Ads\Repositories\AdRepository;
use Modules\Audit\Actions\AuditLogger;

/**
 * What the Admin does to suspend and reinstate an ad (E3-08, D26, D27). A suspension keeps the ad's status in
 * `status_before_suspension` and cancels the open revision (D22); it never frees the slot (the final-suspension rule
 * lives in AllowanceService). Every write is audited in its transaction; the owner mail and the event run after commit.
 * Corrections are sent through AdEditService and decided in AdReviewService.
 */
class SuspensionService
{
    public function __construct(private AdRepository $ads, private AuditLogger $audit) {}

    /**
     * @param  value-of<SuspensionMode>  $mode
     *
     * @throws ApiException 404 unknown ad; 409 `ads.invalid_state` unless the ad is live or paused
     */
    public function suspend(Admin $actor, int $adId, string $reason, string $mode): Ad
    {
        DB::transaction(function () use ($actor, $adId, $reason, $mode): void {
            $ad = $this->lock($adId);
            $before = $ad->status;
            $before->assertCanMoveTo(AdStatus::Suspended);

            $this->cancelOpenRevision($actor, $ad);
            $this->ads->update($ad, [
                'status' => AdStatus::Suspended,
                'status_before_suspension' => $before,
                'suspension_mode' => $mode,
                'suspension_reason' => $reason,
                'correction_count' => 0,
            ]);
            $this->audit->log('ad.suspended', $ad, ['status' => $before->value], ['status' => AdStatus::Suspended->value, 'mode' => $mode], $reason, $actor);

            $ad->user->notify(new AdSuspendedNotification($ad->id, $ad->title, $reason, $mode));
            AdSuspended::dispatch($ad->id, $ad->user_id, $mode, $reason, $actor);
        });

        return $this->show($adId);
    }

    /**
     * @throws ApiException 404 unknown ad; 409 `ads.invalid_state` when the ad is not suspended
     */
    public function reinstate(Admin $actor, int $adId): Ad
    {
        DB::transaction(function () use ($actor, $adId): void {
            $ad = $this->lock($adId);

            if ($ad->status !== AdStatus::Suspended) {
                throw new ApiException(ErrorCode::AdsInvalidState);
            }

            $lifted = $ad->suspensionLifted();
            $ad->status->assertCanMoveTo($lifted['status']);
            $this->cancelOpenRevision($actor, $ad);
            $this->ads->update($ad, $lifted);
            $this->audit->log('ad.reinstated', $ad, ['status' => AdStatus::Suspended->value], ['status' => $lifted['status']->value], actor: $actor);

            $ad->user->notify(new AdReinstatedNotification($ad->id, $ad->title));
            AdReinstated::dispatch($ad->id, $ad->user_id);
        });

        return $this->show($adId);
    }

    /**
     * @throws ApiException
     */
    private function lock(int $adId): Ad
    {
        return $this->ads->findForUpdate($adId) ?? throw new ApiException(ErrorCode::NotFound);
    }

    private function cancelOpenRevision(Admin $actor, Ad $ad): void
    {
        $revision = $this->ads->openRevisionForUpdate($ad);

        if ($revision !== null) {
            $this->ads->updateRevision($revision, ['status' => 'cancelled', 'decided_at' => now(), 'decided_by_admin_id' => $actor->id]);
        }
    }

    /**
     * @throws ApiException
     */
    private function show(int $adId): Ad
    {
        return $this->ads->findForAdmin($adId) ?? throw new ApiException(ErrorCode::NotFound);
    }
}
