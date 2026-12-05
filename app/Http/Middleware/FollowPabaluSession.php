<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\SsoAuthController;
use App\Support\Auth\SsoAccounts;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Satu akun Pabalu per browser: sesi di aplikasi ini mengikuti akun yang masuk di pabalu.id.
 *
 * pabalu.id memasang cookie "pabalu_sso" (id akun) di domain bersama (.pabalu.id) dan menghapusnya saat
 * keluar. Bila akun di sini berbeda dari penanda itu, sesi ini diakhiri lalu masuk ulang lewat SSO dengan
 * akun pabalu.id. Bila penanda hilang (keluar dari pabalu.id), sesi yang masuk lewat SSO ikut diakhiri;
 * sesi login password (akses darurat super admin) tetap berjalan selama tidak ada akun lain di pabalu.id.
 *
 * Penanda hanya dipakai untuk mengakhiri sesi, tidak pernah untuk masuk. Aktif bila PABALU_SSO_SESSION_CHECK=true.
 */
class FollowPabaluSession
{
    public const COOKIE = 'pabalu_sso';

    public const MESSAGE = 'Anda sudah keluar dari Akun Pabalu. Silakan masuk kembali.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null
            || ! config('services.pabalu_sso.session_check')
            || ! SsoAccounts::enabled()
            || $request->routeIs('auth.sso.*')) {
            return $next($request);
        }

        $marker = $request->cookies->get(self::COOKIE);
        $viaSso = (bool) $request->session()->get(SsoAuthController::SESSION_FLAG);

        $matches = $marker === null ? ! $viaSso : $marker === (string) $user->sso_id;

        if ($matches) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Permintaan Livewire / AJAX: halaman dimuat ulang, lalu permintaan GET di bawah yang mengarahkan.
        if ($request->hasHeader('X-Livewire') || $request->expectsJson()) {
            abort(419);
        }

        if ($marker === null) {
            return redirect()->route('login')->with('status', self::MESSAGE);
        }

        // Akun lain aktif di pabalu.id: masuk dengan akun tsb. lalu kembali ke halaman ini.
        $path = '/'.ltrim($request->path(), '/');

        return redirect()->route('auth.sso.redirect', $request->isMethod('GET') && preg_match('#^/(?!/)[A-Za-z0-9/_.-]{0,200}$#', $path) ? ['next' => $path] : []);
    }
}
