<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Auth\SsoAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Masuk / daftar dengan Akun Pabalu (SSO pabalu.id, Laravel Passport).
 * Akun baru langsung masuk lalu diarahkan ke onboarding untuk menyiapkan usaha.
 */
class SsoAuthController extends Controller
{
    /** Sesi web ini masuk lewat SSO → saat logout diarahkan juga ke logout SSO (bila diatur). */
    public const SESSION_FLAG = 'sso_login';

    public function redirect(): SymfonyRedirect|RedirectResponse
    {
        if (! SsoAccounts::enabled()) {
            return redirect()->route('login');
        }

        return Socialite::driver('pabalu')->redirect();
    }

    public function callback(SsoAccounts $accounts): RedirectResponse
    {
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

        Auth::login($user, remember: true);
        session()->regenerate();
        session()->put(self::SESSION_FLAG, true);

        $home = $user->isSuperAdmin() ? route('admin.dashboard', absolute: false) : route('dashboard', absolute: false);

        return redirect()->intended($home);
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['sso' => $message]);
    }
}
