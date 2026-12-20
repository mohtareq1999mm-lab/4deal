<?php

namespace Modules\Ads\Enums;

enum Permission: string
{
    case ReviewAds = 'ads.review';
    case MoveAds = 'ads.move';
    case SuspendAds = 'ads.suspend';
    case PlacementsManage = 'placements.manage';
}
