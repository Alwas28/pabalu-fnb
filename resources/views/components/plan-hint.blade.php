@props(['feature'])

{{-- Keterangan kecil di bawah pengaturan yang terkunci paket langganan. --}}
<p {{ $attributes->merge(['class' => 'f-hint !mt-0']) }}>
    <i class="fa-solid fa-lock mr-1 a-text"></i>{{ $feature->label() }} tidak termasuk paket Anda.
    @can('subscription.manage')
        <a href="{{ route('subscription') }}" wire:navigate class="link">Lihat paket</a>
    @endcan
</p>
