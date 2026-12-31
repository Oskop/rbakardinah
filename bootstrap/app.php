<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
            'active' => \App\Http\Middleware\CheckUserActive::class,
            'api.key' => \App\Http\Middleware\VerifyApiKey::class,
            'api.key.optional_innovations' => \App\Http\Middleware\VerifyOptionalInnovationApiKey::class,
            'api.log' => \App\Http\Middleware\LogApiAccess::class,
            'menu_permission' => \App\Http\Middleware\CheckMenuPermission::class,
        ]);

        $middleware->prependToGroup('web', [
            \App\Http\Middleware\ForceTrustedProxyHttps::class,
        ]);

        $middleware->appendToGroup('web', [
            \App\Http\Middleware\CheckUserActive::class,
            \App\Http\Middleware\VerifySimrsOidcSession::class,
            \App\Http\Middleware\VerifyAuthentikOidcSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
