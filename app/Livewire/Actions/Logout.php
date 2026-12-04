<?php

namespace App\Livewire\Actions;

use App\Http\Controllers\Auth\SsoAuthController;
use App\Support\Auth\SsoAccounts;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class Logout
{
    /**
     * Log the current user out of the application.
     *
     * @return string tujuan setelah keluar: logout SSO pabalu.id bila sesi ini masuk lewat SSO
     *                (dan PABALU_SSO_LOGOUT_URL diatur), selain itu halaman awal.
     */
    public function __invoke(): string
    {
        $viaSso = (bool) Session::get(SsoAuthController::SESSION_FLAG);

        Auth::guard('web')->logout();

        Session::invalidate();
        Session::regenerateToken();

        return ($viaSso ? SsoAccounts::logoutUrl() : null) ?? '/';
    }
}
