<?php

use App\Providers\AppServiceProvider;
use Modules\Admin\AdminServiceProvider;
use Modules\Audit\AuditServiceProvider;
use Modules\Authorization\AuthorizationServiceProvider;
use Modules\Identity\IdentityServiceProvider;
use Modules\Notification\NotificationServiceProvider;
use Modules\Settings\SettingsServiceProvider;

return [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
    AdminServiceProvider::class,
    AuthorizationServiceProvider::class,
    AuditServiceProvider::class,
    SettingsServiceProvider::class,
    NotificationServiceProvider::class,
];
