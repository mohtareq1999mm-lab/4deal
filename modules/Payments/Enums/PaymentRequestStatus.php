<?php

namespace Modules\Payments\Enums;

/**
 * Pending until an Admin acts or the owner cancels; the other three are final (D5).
 */
enum PaymentRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
}
