<?php

use App\Http\Middleware\RoleMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'api.token' => \App\Http\Middleware\ApiToken::class,
        ]);
        // Runs on every web request; only acts when a signed-in user still has a starting password.
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);   // Phase 8: every web + API response
        $middleware->web(append: [
            \App\Http\Middleware\ForcePasswordChange::class,
            \App\Http\Middleware\CheckPermission::class,   // back-office role permissions (C&W OS)
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
