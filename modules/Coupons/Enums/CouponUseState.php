<?php

namespace Modules\Coupons\Enums;

/**
 * Reserved at submit, confirmed at approval, released at rejection or cancel (D9). Reserved and confirmed uses count against the limits (D2).
 */
enum CouponUseState: string
{
    case Reserved = 'reserved';
    case Confirmed = 'confirmed';
    case Released = 'released';
}
