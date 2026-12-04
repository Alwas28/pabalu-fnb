<?php

use App\Livewire\Forms\LoginForm;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] #[Title('Masuk')] class extends Component
{
    public LoginForm $form;

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->form->authenticate();

        Session::regenerate();

        $home = auth()->user()->isSuperAdmin() ? route('admin.dashboard', absolute: false) : route('dashboard', absolute: false);

        $this->redirectIntended(default: $home, navigate: true);
    }
}; ?>

<div>
    @php($ssoEnforced = \App\Support\Auth\SsoAccounts::enforced())

    <div class="mb-6">
        <h2 class="font-display text-2xl font-bold text-pb-text">Masuk ke akunmu</h2>
        <p class="text-[13px] text-pb-muted mt-1">
            {{ $ssoEnforced ? 'Owner & karyawan masuk dengan Akun Pabalu, memakai email yang didaftarkan owner.' : 'Gunakan email dan password yang terdaftar.' }}
        </p>
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <x-input-error :messages="$errors->get('google')" class="mb-4" />
    <x-input-error :messages="$errors->get('sso')" class="mb-4" />

    @if ($ssoEnforced)
        {{-- Semua akun dikelola di pabalu.id (termasuk login Google). Password lokal hanya untuk super admin. --}}
        <x-sso-button label="Masuk dengan Akun Pabalu" />

        <p class="text-center text-[13px] text-pb-muted mt-4">
            Belum punya Akun Pabalu? <a href="{{ \App\Support\Auth\SsoAccounts::registerUrl() }}" class="link">Daftar di pabalu.id</a>
        </p>
        <p class="text-center text-[13px] text-pb-muted mt-1.5">
            <a href="{{ \App\Support\Auth\SsoAccounts::passwordResetUrl() }}" class="link">Lupa kata sandi Akun Pabalu?</a>
        </p>

        <details class="mt-6 border-t border-pb-border pt-4" @if ($errors->has('form.email') || $errors->has('form.password')) open @endif>
            <summary class="cursor-pointer text-[12px] text-pb-muted select-none">Masuk dengan password (khusus admin aplikasi)</summary>
            <div class="mt-4">
    @elseif (\App\Support\Auth\SsoAccounts::enabled())
        <x-sso-button label="Masuk dengan Akun Pabalu" />

        <div class="flex items-center gap-3 my-5 text-[12px] text-pb-muted">
            <span class="h-px flex-1 bg-pb-border"></span>atau masuk karyawan dengan password<span class="h-px flex-1 bg-pb-border"></span>
        </div>
    @elseif (filled(config('services.google.client_id')))
        <x-google-button label="Masuk dengan Google" />

        <div class="flex items-center gap-3 my-5 text-[12px] text-pb-muted">
            <span class="h-px flex-1 bg-pb-border"></span>atau dengan password<span class="h-px flex-1 bg-pb-border"></span>
        </div>
    @endif

    <form wire:submit="login" class="flex flex-col gap-4">
        <!-- Email -->
        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input wire:model="form.email" id="email" type="email" name="email"
                          placeholder="nama@usaha.com" required :autofocus="! $ssoEnforced" autocomplete="username" />
            <x-input-error :messages="$errors->get('form.email')" class="mt-1.5" />
        </div>

        <!-- Password -->
        <div x-data="{ show: false }">
            <div class="flex items-center justify-between">
                <x-input-label for="password" value="Password" />
                @if (Route::has('password.request'))
                    <a class="link text-xs mb-[5px]" href="{{ route('password.request') }}" wire:navigate>Lupa password?</a>
                @endif
            </div>
            <div class="relative">
                <x-text-input wire:model="form.password" id="password" name="password" class="pr-10"
                              x-bind:type="show ? 'text' : 'password'" type="password"
                              placeholder="••••••••" required autocomplete="current-password" />
                <button type="button" @click="show = ! show" tabindex="-1"
                        class="absolute inset-y-0 right-0 px-3 text-pb-muted hover:text-pb-text"
                        :aria-label="show ? 'Sembunyikan password' : 'Tampilkan password'">
                    <i class="fa-solid" :class="show ? 'fa-eye-slash' : 'fa-eye'"></i>
                </button>
            </div>
            <x-input-error :messages="$errors->get('form.password')" class="mt-1.5" />
        </div>

        <!-- Remember Me -->
        <label for="remember" class="inline-flex items-center gap-2 cursor-pointer w-fit">
            <input wire:model="form.remember" id="remember" type="checkbox" class="f-check" name="remember">
            <span class="text-[13px] text-pb-sub">Ingat saya</span>
        </label>

        <x-primary-button class="w-full mt-1 py-2.5" wire:loading.attr="disabled" wire:target="login">
            <span wire:loading.remove wire:target="login"><i class="fa-solid fa-right-to-bracket"></i></span>
            <span wire:loading wire:target="login"><i class="fa-solid fa-spinner fa-spin"></i></span>
            Masuk
        </x-primary-button>

        @if ($ssoEnforced)
            {{-- tautan daftar sudah di atas --}}
        @elseif (\App\Support\Auth\SsoAccounts::enabled())
            <p class="text-center text-[13px] text-pb-muted">
                Belum punya akun? <a href="{{ \App\Support\Auth\SsoAccounts::registerUrl() }}" class="link">Daftar di pabalu.id</a>
            </p>
        @elseif (Route::has('register'))
            <p class="text-center text-[13px] text-pb-muted">
                Belum punya akun? <a href="{{ route('register') }}" wire:navigate class="link">Daftar sebagai pemilik</a>
            </p>
        @endif
    </form>

    @if ($ssoEnforced)
            </div>
        </details>
    @endif
</div>
