<?php

use App\Providers\AppServiceProvider;
use App\Support\Docs\DocsServiceProvider;
use Modules\Admin\AdminServiceProvider;
use Modules\Audit\AuditServiceProvider;
use Modules\Authorization\AuthorizationServiceProvider;
use Modules\Identity\IdentityServiceProvider;
use Modules\Notification\NotificationServiceProvider;
use Modules\Settings\SettingsServiceProvider;

return [
    AppServiceProvider::class,
    DocsServiceProvider::class,
    DocsServiceProvider::class,
    IdentityServiceProvider::class,
    AdminServiceProvider::class,
    AuthorizationServiceProvider::class,
    AuditServiceProvider::class,
    SettingsServiceProvider::class,
    NotificationServiceProvider::class,
];
