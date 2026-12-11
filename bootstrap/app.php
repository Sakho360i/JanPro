<?php

use App\Http\Middleware\BlockScanners;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\LogoutInactiveUsers;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);
        // Derrière un hébergeur (Render, etc.) : faire confiance au proxy pour HTTPS.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : explode(',', $proxies));
        }
        // Sur toutes les requêtes, juste après la lecture de la vraie adresse IP (proxy) :
        // les sondes de scanners sont refusées sans toucher à l'application.
        $middleware->append(BlockScanners::class);
        $middleware->web(append: [
            SecurityHeaders::class,
            LogoutInactiveUsers::class,
            'throttle:global',
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
