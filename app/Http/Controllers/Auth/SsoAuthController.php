<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Auth\PabaluOutletSync;
use App\Support\Auth\SsoAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Masuk dengan Akun Pabalu (SSO pabalu.id, Laravel Passport).
 *
 * pabalu.id membuka /auth/sso/redirect?outlet=<id outlet pabalu.id> saat pengguna memilih outlet F&B.
 * Setelah SSO, outlet F&B dari pabalu.id disinkronkan (bisnis/outlet dibuat bila belum ada) dan
 * outlet yang dipilih langsung diaktifkan. Rute ini sengaja tidak memakai middleware guest agar
 * pengguna yang sudah masuk tetap bisa berpindah outlet / akun dari pabalu.id.
 */
class SsoAuthController extends Controller
{
    /** Sesi web ini masuk lewat SSO → saat logout diarahkan juga ke logout SSO (bila diatur). */
    public const SESSION_FLAG = 'sso_login';

    /** Outlet pabalu.id yang dipilih, dibawa melewati proses SSO. */
    public const OUTLET_SESSION = 'sso_outlet';

    /** Halaman tujuan setelah masuk (?next=, hanya path di aplikasi ini), mis. /admin/roles dari panel admin pabalu.id. */
    public const NEXT_SESSION = 'sso_next';

    public function redirect(Request $request): SymfonyRedirect|RedirectResponse
    {
        if (! SsoAccounts::enabled()) {
            return redirect()->route('login');
        }

        $outlet = (string) $request->query('outlet', '');
        preg_match('/^[A-Za-z0-9-]{1,64}$/', $outlet)
            ? $request->session()->put(self::OUTLET_SESSION, $outlet)
            : $request->session()->forget(self::OUTLET_SESSION);

        $next = (string) $request->query('next', '');
        preg_match('#^/(?!/)[A-Za-z0-9/_.-]{0,200}$#', $next)
            ? $request->session()->put(self::NEXT_SESSION, $next)
            : $request->session()->forget(self::NEXT_SESSION);

        return Socialite::driver('pabalu')->redirect();
    }

    public function callback(Request $request, SsoAccounts $accounts, PabaluOutletSync $outlets): RedirectResponse
    {
        $requestedOutlet = $request->session()->pull(self::OUTLET_SESSION);
        $next = $request->session()->pull(self::NEXT_SESSION);

        try {
            $sso = Socialite::driver('pabalu')->user();
        } catch (Throwable) {
            return $this->fail('Gagal terhubung dengan Akun Pabalu. Silakan coba lagi.');
        }

        $profile = ($sso instanceof AbstractUser ? $sso->getRaw() : []) + [
            'id' => $sso->getId(), 'name' => $sso->getName(), 'email' => $sso->getEmail(),
        ];

        try {
            $user = $accounts->resolve($profile);
        } catch (ValidationException $e) {
            return $this->fail((string) collect($e->errors())->flatten()->first());
        }

        $synced = $outlets->sync($user, $profile);

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_FLAG, true);

        $active = $outlets->activate($user, $requestedOutlet);

        if ($synced['skipped'] !== []) {
            $request->session()->flash('toast', 'Outlet '.implode(', ', $synced['skipped']).' belum ditambahkan. '.$synced['limit_message']);
        } elseif ($active !== null) {
            $request->session()->flash('toast', "Outlet aktif: {$active->name}.");
        }

        if ($next !== null) {
            if (! str_starts_with($next, '/admin') || $user->isSuperAdmin()) {
                return redirect($next);
            }

            $request->session()->flash('toast', 'Akun ini bukan super admin di aplikasi ini. Super admin tidak boleh menjadi owner/karyawan sebuah bisnis.');
        }

        if ($user->isSuperAdmin()) {
            return redirect()->intended(route('admin.dashboard', absolute: false));
        }

        // Outlet dipilih dari pabalu.id → langsung ke dashboard outlet tsb., abaikan URL tujuan lama.
        return $active !== null
            ? redirect()->route('dashboard')
            : redirect()->intended(route('dashboard', absolute: false));
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['sso' => $message]);
    }
}
