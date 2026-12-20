<?php

namespace Modules\Settings\Enums;

enum Permission: string
{
    case View = 'settings.view';
    case Update = 'settings.update';
    case UpdatePaymentMethods = 'settings.update_payment_methods';
    case LegalEdit = 'legal.edit';
    case LegalPublish = 'legal.publish';
    case HomeEdit = 'home.edit';
    case PagesEdit = 'pages.edit';
    case PagesPublish = 'pages.publish';
}
