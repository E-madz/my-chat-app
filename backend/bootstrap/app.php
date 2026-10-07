<?php

use App\Http\Middleware\EnsureAllowedOrigin;
use App\Http\Middleware\SetCurrentWorkspace;
use App\Http\Middleware\TouchVisitor;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // POST /api/v1/broadcasting/auth: channel authorization is decided by the
    // per-channel guards in routes/channels.php, so no auth middleware here.
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api/v1', 'middleware' => ['api']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'widget.origin' => EnsureAllowedOrigin::class,
            'widget.touch' => TouchVisitor::class,
            'panel.workspace' => SetCurrentWorkspace::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
