<?php

use App\Console\Commands\ReleaseExpiredOrders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
        ]);

        // Guest web diarahkan ke beranda; request API tetap dibalas 401 JSON
        // oleh exception renderer (tanpa route 'login' bawaan yang tidak ada).
        $middleware->redirectGuestsTo(fn () => '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $renderJson = fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        // Validasi form → 422 envelope { errors: { field: [pesan] } }
        $exceptions->render(function (ValidationException $e, Request $request) use ($renderJson) {
            if ($renderJson($request)) {
                return response()->json([
                    'data' => null,
                    'meta' => null,
                    'errors' => $e->errors(),
                ], 422);
            }
        });

        // HttpException (401/403/404/409/429/...) → envelope { errors: { message } }
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($renderJson) {
            if ($renderJson($request)) {
                return response()->json([
                    'data' => null,
                    'meta' => null,
                    'errors' => ['message' => $e->getMessage() !== '' ? $e->getMessage() : 'Terjadi kesalahan.'],
                ], $e->getStatusCode());
            }
        });

        // Unauthenticated di area API → 401 JSON (bukan redirect ke route login)
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'data' => null,
                    'meta' => null,
                    'errors' => ['message' => 'Silakan login terlebih dahulu.'],
                ], 401);
            }
        });
    })->create();
