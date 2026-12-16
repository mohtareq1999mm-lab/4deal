<?php

namespace Modules\Notification;

use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Notification\Repositories\EloquentNotificationRepository;
use Modules\Notification\Repositories\EloquentReminderRepository;
use Modules\Notification\Repositories\NotificationRepository;
use Modules\Notification\Repositories\ReminderRepository;
use Modules\Notification\Services\ReminderService;

class NotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NotificationRepository::class, EloquentNotificationRepository::class);
        $this->app->bind(ReminderRepository::class, EloquentReminderRepository::class);
    }

    public function boot(): void
    {
        Event::listen(NotificationSent::class, [ReminderService::class, 'markDelivered']);

        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Route::prefix('api/v1')
            ->middleware('api')
            ->group(__DIR__.'/routes.php');
    }
}
