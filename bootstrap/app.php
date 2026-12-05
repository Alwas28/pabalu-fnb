<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureBusinessContext;
use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\FollowPabaluSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'business' => EnsureBusinessContext::class,
            'active' => EnsureAccountIsActive::class,
            'super-admin' => EnsureSuperAdmin::class,
            'feature' => EnsureFeature::class,
            'ability' => CheckForAnyAbility::class,
            'abilities' => CheckAbilities::class,
        ]);

        // Akun yang dinonaktifkan super admin langsung keluar dari semua halaman web.
        $middleware->web(append: [EnsureAccountIsActive::class, FollowPabaluSession::class]);
        // Penanda sesi dari pabalu.id (domain bersama) tidak dienkripsi: isinya hanya id akun.
        $middleware->encryptCookies(except: [FollowPabaluSession::COOKIE]);

        // Di balik Cloudflare / load balancer: percayai skema (https), port & IP asli pengunjung.
        // X-Forwarded-Host sengaja TIDAK dipercaya agar tautan reset password tidak bisa dibelokkan ke domain lain.
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
