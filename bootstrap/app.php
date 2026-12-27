<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\EnsureStoreAccess;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The framework default redirects guests to route('login'), which this API-only app
        // does not define: any guest request without `Accept: application/json` became a 500.
        $middleware->redirectGuestsTo(fn () => null);

        $middleware->appendToGroup('api', [
            EnsureStoreAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (!$request->expectsJson() && !$request->is('api/*')) {
                return null;
            }

            return response()->json([
                'status' => 'gagal',
                'message' => 'belum login atau token tidak valid',
                'data' => null,
            ], 401);
        });

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (!$request->expectsJson() && !$request->is('api/*')) {
                return null;
            }

            return response()->json([
                'status' => 'gagal',
                'message' => $exception->validator->errors()->first() ?: $exception->getMessage(),
                'data' => null,
            ], $exception->status);
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if (!$request->expectsJson() && !$request->is('api/*')) {
                return null;
            }

            return response()->json([
                'status' => 'gagal',
                'message' => $exception->getMessage() ?: 'request gagal',
                'data' => null,
            ], $exception->getStatusCode());
        });
    })->create();
