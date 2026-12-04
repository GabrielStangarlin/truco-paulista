<?php

use App\Http\Middleware\EnsurePlayerIdentity;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Atrás do proxy do Coolify/Traefik: confiar nos cabeçalhos X-Forwarded-* (IP real e HTTPS).
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            SecurityHeaders::class,
            EnsurePlayerIdentity::class,
            HandleInertiaRequests::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Demasiados pedidos: mensagem em português, em JSON para a mesa ou como aviso na página.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            $wait = (int) ($e->getHeaders()['Retry-After'] ?? 60);
            $message = "Demasiados pedidos. Espera {$wait} s e tenta de novo.";

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 429, $e->getHeaders());
            }

            return back()->with('error', $message)->withHeaders($e->getHeaders());
        });
    })->create();
