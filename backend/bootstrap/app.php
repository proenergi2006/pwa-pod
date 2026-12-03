<?php

use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\TmsApiKey;
use App\Http\Middleware\TokenFromQueryString;
use App\Http\Middleware\TrustProxies;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // App ini murni API (tidak ada halaman login web) — jangan pernah coba
        // redirect ke route('login') yang tidak ada (menyebabkan crash 500
        // RouteNotFoundException untuk request tanpa header Accept: application/json).
        $middleware->redirectGuestsTo(fn () => null);

        $middleware->api(prepend: [
            TokenFromQueryString::class,
            ForceJsonResponse::class,
        ]);

        // IP klien asli di belakang proxy (lihat App\Http\Middleware\TrustProxies) —
        // wajib agar throttle per-IP tidak menjadi kuota tunggal bersama semua driver.
        $middleware->replace(\Illuminate\Http\Middleware\TrustProxies::class, TrustProxies::class);

        $middleware->alias([
            'tms.apikey' => TmsApiKey::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
        });

        // Sentry (lihat config/sentry.php) — no-op sepenuhnya kalau
        // SENTRY_LARAVEL_DSN kosong di .env, jadi aman didaftarkan selalu.
        // Sebelumnya error 500 di produksi hanya diketahui kalau driver/
        // dispatcher lapor manual atau seseorang cek storage/logs sendiri.
        Integration::handles($exceptions);
    })->create();
