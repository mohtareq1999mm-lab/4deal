<?php

namespace Modules\Reports\Enums;

/**
 * Epic 9 D17, D18: a new report is open until an Admin handles it.
 */
enum ReportStatus: string
{
    case Open = 'open';
    case Handled = 'handled';
}
