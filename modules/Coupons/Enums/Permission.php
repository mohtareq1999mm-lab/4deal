<?php

namespace Modules\Coupons\Enums;

enum Permission: string
{
    case ViewCoupons = 'coupons.view';
    case ManageCoupons = 'coupons.manage';
}
