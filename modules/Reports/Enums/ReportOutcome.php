<?php

namespace Modules\Reports\Enums;

/**
 * Epic 9 D18: what the Admin did with a handled report.
 */
enum ReportOutcome: string
{
    case Dismissed = 'dismissed';
    case AdSuspended = 'ad_suspended';
}
