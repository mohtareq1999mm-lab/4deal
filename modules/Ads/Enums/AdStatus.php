<?php

namespace Modules\Ads\Enums;

use App\Support\Api\ApiException;
use App\Support\Api\ErrorCode;

/**
 * The life cycle of an ad (D23) and the one table of allowed moves. Deletion is a soft delete, not a status.
 * Every status change goes through assertCanMoveTo(); a refused move is 409 `ads.invalid_state`.
 */
enum AdStatus: string
{
    case Pending = 'pending';
    case Live = 'live';
    case Paused = 'paused';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Suspended = 'suspended';

    /**
     * @return list<self>
     */
    public function allowedMoves(): array
    {
        return match ($this) {
            self::Pending => [self::Live, self::Rejected],
            self::Live => [self::Paused, self::Expired, self::Suspended],
            self::Paused => [self::Live, self::Expired, self::Suspended],
            self::Rejected => [self::Pending],
            self::Expired => [self::Live],
            self::Suspended => [self::Live, self::Paused, self::Expired],
        };
    }

    public function canMoveTo(self $target): bool
    {
        return in_array($target, $this->allowedMoves(), true);
    }

    public function assertCanMoveTo(self $target): void
    {
        if (! $this->canMoveTo($target)) {
            throw new ApiException(ErrorCode::AdsInvalidState);
        }
    }
}
