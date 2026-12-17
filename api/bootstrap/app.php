<?php

declare(strict_types=1);

use App\Http\Middleware\DropResponse;
use App\Http\Middleware\RequestId;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Problems\ProblemRenderer;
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
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        // API only: there is no login page to redirect guests to.
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->append(SecurityHeaders::class);
        // First in, last out: the ID is in the log context for everything after it, errors included.
        $middleware->prepend(RequestId::class);
        // Test-only switch, inert outside local and demo (docs/API.md). Outside the route
        // middleware, so Idempotent stores the response before this breaks it.
        $middleware->api(append: [DropResponse::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Every API error uses one shape (docs/API.md, Errors).
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->is('problems/*') || $request->expectsJson()) {
                return app(ProblemRenderer::class)->render($e);
            }

            return null;
        });
    })->create();
