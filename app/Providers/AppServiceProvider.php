<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

use Illuminate\Support\Facades\Gate;
use App\Models\User;
use App\Services\Notifications\Drivers\TemanEratWhatsAppDriver;
use App\Services\Notifications\Events\RkbmdForwardedHandler;
use App\Services\Notifications\Events\RkbmdRepliedHandler;
use App\Services\Notifications\Events\RkbmdReplyUpdatedHandler;
use App\Services\Notifications\Events\RkbmdSubmittedHandler;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Notifications\NotificationEventRegistry;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(NotificationEventRegistry::class, function ($app) {
            $registry = new NotificationEventRegistry();

            // Daftarkan driver channel pengiriman eksternal
            $registry->registerChannel($app->make(TemanEratWhatsAppDriver::class));

            // Daftarkan handler event notifikasi (RKBMD & event modul lain di masa depan)
            $registry->registerHandler($app->make(RkbmdSubmittedHandler::class));
            $registry->registerHandler($app->make(RkbmdForwardedHandler::class));
            $registry->registerHandler($app->make(RkbmdRepliedHandler::class));
            $registry->registerHandler($app->make(RkbmdReplyUpdatedHandler::class));

            return $registry;
        });

        $this->app->singleton(NotificationDispatcher::class, function ($app) {
            return new NotificationDispatcher($app->make(NotificationEventRegistry::class));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('propose-rba', function (User $user) {
            return $user->isProposer();
        });
    }
}
