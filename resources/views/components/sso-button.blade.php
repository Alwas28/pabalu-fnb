@props(['label' => 'Lanjutkan dengan Akun Pabalu'])

{{-- Tampil hanya bila SSO Akun Pabalu (pabalu.id) diatur. Link biasa (bukan wire:navigate) karena menuju halaman pabalu.id. --}}
@if (\App\Support\Auth\SsoAccounts::enabled())
    <a href="{{ route('auth.sso.redirect') }}"
       {{ $attributes->merge(['class' => 'btn btn-primary w-full justify-center py-2.5 !font-semibold']) }}>
        <img src="{{ asset('img/logo-mark.png') }}" alt="" class="w-[18px] h-[18px] rounded bg-white p-px">
        {{ $label }}
    </a>
@endif
