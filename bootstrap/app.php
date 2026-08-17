<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Provider/payment webhooks are server-to-server POSTs with no session
        // or CSRF token. The TransactPay webhook is authenticated instead by
        // re-verifying every event against the provider's API before crediting.
        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
        ]);

        // The maintenance-mode unlock cookie holds a random secret token (a
        // bearer value), not sensitive data, and is read before the session is
        // available, so it's exempt from cookie encryption.
        $middleware->encryptCookies(except: [
            'maint_bypass',
        ]);

        // App-level maintenance mode (admin-toggleable Setting). Appended so it
        // runs after session/auth start and can read the current user.
        $middleware->web(append: [
            \App\Http\Middleware\CheckMaintenanceMode::class,
        ]);

        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureUserIsAdmin::class,
            'crypto-deposits-enabled' => \App\Http\Middleware\EnsureCryptoDepositsAreEnabled::class,
            'manual-deposits-enabled' => \App\Http\Middleware\EnsureManualDepositsAreEnabled::class,
            'api.key' => \App\Http\Middleware\AuthenticateApiKey::class,
            'api.scope' => \App\Http\Middleware\EnsureApiScope::class,
            'vendor' => \App\Http\Middleware\EnsureUserIsVendor::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
