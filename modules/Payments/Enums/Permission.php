<?php

namespace Modules\Payments\Enums;

enum Permission: string
{
    case ViewPayments = 'payments.view';
    case ApprovePayments = 'payments.approve';
    case RejectPayments = 'payments.reject';
}
