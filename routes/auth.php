<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\SsoAuthController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Middleware\RedirectRegistrationToPabalu;
use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

// Masuk dengan Akun Pabalu (SSO pabalu.id). Tanpa middleware guest: pabalu.id juga memakainya
// untuk membuka outlet tertentu (?outlet=) walau pengguna sudah masuk di aplikasi ini.
Route::get('auth/sso/redirect', [SsoAuthController::class, 'redirect'])
    ->middleware('throttle:20,1')
    ->name('auth.sso.redirect');

Route::get('auth/sso/callback', [SsoAuthController::class, 'callback'])
    ->middleware('throttle:20,1')
    ->name('auth.sso.callback');

Route::middleware('guest')->group(function () {
    // Saat SSO aktif, pendaftaran hanya di pabalu.id (RedirectRegistrationToPabalu).
    Volt::route('register', 'pages.auth.register')
        ->middleware(RedirectRegistrationToPabalu::class)
        ->name('register');

    Volt::route('login', 'pages.auth.login')
        ->name('login');

    // Daftar & masuk dengan akun Google.
    Route::get('auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->middleware('throttle:20,1')
        ->name('auth.google.redirect');

    Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->middleware('throttle:20,1')
        ->name('auth.google.callback');

    Volt::route('register/google', 'pages.auth.google-register')
        ->middleware(RedirectRegistrationToPabalu::class)
        ->name('register.google');

    // Daftar dengan email: akun dibuat setelah PIN dari email benar.
    Volt::route('register/verify', 'pages.auth.register-verify')
        ->middleware(RedirectRegistrationToPabalu::class)
        ->name('register.verify');

    Volt::route('forgot-password', 'pages.auth.forgot-password')
        ->name('password.request');

    Volt::route('reset-password/{token}', 'pages.auth.reset-password')
        ->name('password.reset');
});

Route::middleware('auth')->group(function () {
    Volt::route('verify-email', 'pages.auth.verify-email')
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Volt::route('confirm-password', 'pages.auth.confirm-password')
        ->name('password.confirm');

    // Keluar lewat form biasa (mis. dari halaman error); sesi SSO ikut keluar dari pabalu.id.
    Route::post('logout', fn (Logout $logout) => redirect($logout()))->name('logout');
});
