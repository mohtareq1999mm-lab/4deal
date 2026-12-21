<?php

namespace Modules\Ads\Services;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;
use App\Support\Time\BusinessTime;
use Carbon\CarbonImmutable;
use Modules\Ads\Enums\AdStatus;
use Modules\Ads\Enums\SuspensionMode;
use Modules\Ads\Models\Ad;
use Modules\Ads\Repositories\AdRepository;
use Modules\Identity\Models\User;
use Modules\Identity\Repositories\UserRepository;
use Modules\Settings\Settings;

/**
 * The free allowance (D5 to D13): every slot rule lives here. A slot is held by every ad that is not deleted and not
 * rejected (`holdsSlot`), except a "final" suspended ad once a month has passed since its publication and renewal is on.
 * Held slots are computed from the ads, so no job frees slots. The packages epic adds its own adapter later.
 */
class AllowanceService
{
    public function __construct(
        private AdRepository $ads,
        private UserRepository $users,
        private Settings $settings,
        private BusinessTime $time,
    ) {}

    /**
     * @return array{slots: int, used: int, free: int, renews_monthly: bool, duration_days: int}
     */
    public function summary(User $user): array
    {
        $slots = $this->slots();
        $used = $this->heldSlots($user);

        return [
            'slots' => $slots,
            'used' => $used,
            'free' => max(0, $slots - $used),
            'renews_monthly' => $this->renewalIsOn(),
            'duration_days' => (int) $this->settings->get('free_ad_duration_days'),
        ];
    }

    public function heldSlots(User $user): int
    {
        return $this->ads->slotCandidates($user->id)->filter(fn (Ad $ad): bool => $this->holdsSlot($ad))->count();
    }

    /**
     * Takes one slot for a new ad or a resubmission. Call it inside the write transaction: it locks the user row, so two
     * parallel submits cannot both pass the limit (D8). Refuses with 409 `ads.no_free_slot`.
     *
     * @throws ApiException
     */
    public function takeSlot(User $user): void
    {
        $locked = $this->users->findForUpdate($user->id);

        if ($this->heldSlots($locked) >= $this->slots()) {
            throw new ApiException(ErrorCode::AdsNoFreeSlot);
        }
    }

    /**
     * The one "holds a slot" rule. Pass an ad that is not soft-deleted.
     */
    public function holdsSlot(Ad $ad): bool
    {
        if ($ad->status === AdStatus::Rejected) {
            return false;
        }

        $isFinalSuspension = $ad->status === AdStatus::Suspended && $ad->suspension_mode === SuspensionMode::Final->value;

        return ! ($isFinalSuspension && $ad->published_at !== null && $this->renewalIsOn() && $this->time->monthlyCycle($ad->published_at, 1)->lessThanOrEqualTo(now()));
    }

    /**
     * When an expired ad can be renewed (D12, D13); null when it cannot be, renewal is off, or the ad is paid (D14: a package renews it).
     */
    public function renewableAt(Ad $ad): ?CarbonImmutable
    {
        if ($ad->status !== AdStatus::Expired || $ad->published_at === null || $ad->subscription_id !== null || ! $this->renewalIsOn()) {
            return null;
        }

        return $this->time->monthlyCycle($ad->published_at, 1);
    }

    private function slots(): int
    {
        return (int) $this->settings->get('free_ad_slots');
    }

    private function renewalIsOn(): bool
    {
        return (bool) $this->settings->get('free_allowance_renews_monthly');
    }
}
