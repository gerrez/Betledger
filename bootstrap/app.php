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
    )
    ->withMiddleware(function (Middleware $middleware) {
        // The bets list's pick filter matches a pick exactly; the middleware would also strip
        // characters that aren't spaces (a pasted non-breaking space) from it.
        $middleware->trimStrings(except: ['pick']);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // The API always answers in JSON (401, 422, …), also without an `Accept` header.
        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => $request->is('api/*') || $request->expectsJson());
    })->create();
