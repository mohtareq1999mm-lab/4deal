<?php

namespace Modules\Ads\Enums;

use Modules\Ads\Models\Ad;

/**
 * What a review queue item is (E3-02). A pending ad is `new`, or `resubmit` once it was rejected before; every other
 * item is the type of the ad's open revision.
 */
enum ReviewType: string
{
    case New = 'new';
    case Resubmit = 'resubmit';
    case Edit = 'edit';
    case Replace = 'replace';
    case Correction = 'correction';

    /**
     * Load `openRevision` first.
     */
    public static function of(Ad $ad): self
    {
        if ($ad->status === AdStatus::Pending) {
            return $ad->rejection_reason === null ? self::New : self::Resubmit;
        }

        return self::from($ad->openRevision->type);
    }
}
