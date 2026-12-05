<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Panggilan server-ke-server dari pabalu.id: wajib Bearer = PABALU_SSO_SYNC_SECRET.
 * Kunci kosong = fitur nonaktif (404), kunci salah = 401.
 */
class VerifyPabaluSyncSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.pabalu_sso.sync_secret');

        abort_if($secret === '', 404);
        abort_unless(hash_equals($secret, (string) $request->bearerToken()), 401);

        return $next($request);
    }
}
