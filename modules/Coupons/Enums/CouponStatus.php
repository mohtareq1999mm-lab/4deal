<?php

namespace Modules\Coupons\Enums;

/**
 * The status of a coupon, first match wins (D12): used, reserved, disabled, expired, unused.
 */
enum CouponStatus: string
{
    case Used = 'used';
    case Reserved = 'reserved';
    case Disabled = 'disabled';
    case Expired = 'expired';
    case Unused = 'unused';
}
