<?php

namespace Modules\Reports\Enums;

enum Permission: string
{
    case HandleReports = 'reports.handle';
    case ManageReportReasons = 'report_reasons.manage';
}
