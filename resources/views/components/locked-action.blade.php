@props(['label', 'icon', 'feature' => null, 'title' => null])

{{-- Pengganti tombol aksi yang terkunci paket: owner diarahkan ke halaman Langganan, pengguna lain tidak melihat apa-apa. --}}
@can('subscription.manage')
    <a href="{{ route('subscription') }}" wire:navigate title="{{ $title ?? $feature?->label().' — perlu upgrade paket' }}"
       {{ $attributes->merge(['class' => 'btn btn-secondary !px-3 sm:!px-[18px] opacity-70']) }}>
        <i class="fa-solid {{ $icon }}"></i><span class="hidden sm:inline">{{ $label }}</span><i class="fa-solid fa-lock text-[10px] a-text"></i>
    </a>
@endcan
