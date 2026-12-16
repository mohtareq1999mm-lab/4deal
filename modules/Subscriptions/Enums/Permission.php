<?php

namespace Modules\Subscriptions\Enums;

enum Permission: string
{
    case ManagePackages = 'packages.manage';
    case GiftSubscriptions = 'subscriptions.gift';
    case ViewSubscriptions = 'subscriptions.view';
}
