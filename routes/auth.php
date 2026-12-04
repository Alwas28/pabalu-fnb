<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\SsoAuthController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::middleware('guest')->group(function () {
    Volt::route('register', 'pages.auth.register')
        ->name('register');

    Volt::route('login', 'pages.auth.login')
        ->name('login');

    // Masuk / daftar dengan Akun Pabalu (SSO pabalu.id).
    Route::get('auth/sso/redirect', [SsoAuthController::class, 'redirect'])
        ->middleware('throttle:20,1')
        ->name('auth.sso.redirect');

    Route::get('auth/sso/callback', [SsoAuthController::class, 'callback'])
        ->middleware('throttle:20,1')
        ->name('auth.sso.callback');

    // Daftar & masuk dengan akun Google.
    Route::get('auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->middleware('throttle:20,1')
        ->name('auth.google.redirect');

    Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->middleware('throttle:20,1')
        ->name('auth.google.callback');

    Volt::route('register/google', 'pages.auth.google-register')
        ->name('register.google');

    // Daftar dengan email: akun dibuat setelah PIN dari email benar.
    Volt::route('register/verify', 'pages.auth.register-verify')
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
});
