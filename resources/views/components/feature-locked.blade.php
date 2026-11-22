@props(['feature'])

{{-- Kartu pengganti konten yang terkunci paket langganan. $feature: App\Enums\Feature. --}}
<div {{ $attributes->merge(['class' => 'card animate-fadeUp']) }}>
    <div class="card-body flex flex-col items-center text-center gap-3 !py-10">
        <span class="grid h-12 w-12 place-items-center rounded-2xl a-bg-lt a-text"><i class="fa-solid fa-lock text-lg"></i></span>
        <div>
            <div class="font-display text-base font-bold text-pb-text">{{ $feature->label() }}</div>
            <p class="text-[13px] text-pb-muted mt-1 max-w-md">
                Fitur ini tidak termasuk paket <b>{{ auth()->user()->activeBusiness()?->entitlements()->planName() }}</b>.
                Upgrade paket langganan untuk membukanya.
            </p>
        </div>
        @can('subscription.manage')
            <a href="{{ route('subscription') }}" wire:navigate class="btn btn-primary"><i class="fa-solid fa-crown"></i>Lihat Paket</a>
        @else
            <p class="text-[12px] text-pb-muted">Hubungi pemilik usaha untuk upgrade paket.</p>
        @endcan
    </div>
</div>
