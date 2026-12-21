<?php

namespace Modules\Ads\Enums;

/**
 * The `ads.suspension_mode` values (E3-08): `correction` lets the owner send corrections, `final` does not.
 */
enum SuspensionMode: string
{
    case Correction = 'correction';
    case Final = 'final';
}
