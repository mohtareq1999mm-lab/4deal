<?php

use App\Providers\AppServiceProvider;
use App\Support\Docs\DocsServiceProvider;
use Modules\Admin\AdminServiceProvider;
use Modules\Ads\AdsServiceProvider;
use Modules\Audit\AuditServiceProvider;
use Modules\Authorization\AuthorizationServiceProvider;
use Modules\Catalog\CatalogServiceProvider;
use Modules\Coupons\CouponsServiceProvider;
use Modules\Identity\IdentityServiceProvider;
use Modules\Locations\LocationsServiceProvider;
use Modules\Notification\NotificationServiceProvider;
use Modules\Payments\PaymentsServiceProvider;
use Modules\Reports\ReportsServiceProvider;
use Modules\Reviews\ReviewsServiceProvider;
use Modules\Settings\SettingsServiceProvider;
use Modules\Subscriptions\SubscriptionsServiceProvider;

return [
    AppServiceProvider::class,
    DocsServiceProvider::class,
    IdentityServiceProvider::class,
    AdminServiceProvider::class,
    AuthorizationServiceProvider::class,
    AuditServiceProvider::class,
    SettingsServiceProvider::class,
    NotificationServiceProvider::class,
    CatalogServiceProvider::class,
    LocationsServiceProvider::class,
    AdsServiceProvider::class,
    SubscriptionsServiceProvider::class,
    PaymentsServiceProvider::class,
    CouponsServiceProvider::class,
    ReviewsServiceProvider::class,
    ReportsServiceProvider::class,
];
