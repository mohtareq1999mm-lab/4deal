<?php

namespace Modules\Reviews\Enums;

/**
 * Epic 9 D5, D6: every new or edited review is pending until the Admin approves or rejects it.
 */
enum ReviewStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
