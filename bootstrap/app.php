<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => \Illuminate\Support\Facades\Route::group([], base_path('routes/salon.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'shop' => \App\Http\Middleware\EnsureShop::class,
        ]);
        // abonnement aux notifications : protégé par le lien secret de la carte ; sans CSRF, une appli installée
        // restée ouverte longtemps (session expirée) peut encore s'abonner
        $middleware->validateCsrfTokens(except: ['c/*/k/*/push', 'c/*/k/*/push/log']);
        $middleware->redirectUsersTo(fn () => route('dashboard'));
        $middleware->web(append: [\App\Http\Middleware\PanelLocale::class, \App\Http\Middleware\RunDailyTasks::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
