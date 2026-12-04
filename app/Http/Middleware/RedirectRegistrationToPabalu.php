<?php

namespace App\Http\Middleware;

use App\Support\Auth\SsoAccounts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Saat SSO Akun Pabalu aktif, semua akun baru dibuat di pabalu.id:
 * halaman daftar di aplikasi ini dialihkan ke halaman daftar pabalu.id.
 */
class RedirectRegistrationToPabalu
{
    public function handle(Request $request, Closure $next): Response
    {
        if (SsoAccounts::enabled()) {
            return redirect()->away(SsoAccounts::registerUrl());
        }

        return $next($request);
    }
}
