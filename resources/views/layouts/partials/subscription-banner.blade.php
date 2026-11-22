{{-- Pengingat masa berlaku paket untuk owner: tampil 7 hari sebelum berakhir & selama masa tenggang. --}}
@php
    $bannerBusiness = auth()->user()->activeBusiness();
    $bannerEnt = $bannerBusiness?->entitlements();
@endphp
@if ($bannerEnt && auth()->user()->can('subscription.manage') && $bannerEnt->endsSoon() && ! request()->routeIs('subscription'))
    @php $tz = $bannerBusiness->timezone; @endphp
    <div class="card mb-5 animate-fadeUp" style="border-color: rgba(var(--ac-rgb), .45)">
        <div class="card-body flex flex-wrap items-center gap-3 text-[13px] !py-3">
            <i class="fa-solid {{ $bannerEnt->inGracePeriod() ? 'fa-triangle-exclamation' : 'fa-hourglass-half' }} a-text"></i>
            <div class="flex-1 min-w-[200px]">
                @if ($bannerEnt->inGracePeriod())
                    Paket <b>{{ $bannerEnt->planName() }}</b> sudah berakhir. Masa tenggang sampai
                    <b>{{ $bannerEnt->subscription->graceEndsAt()->timezone($tz)->translatedFormat('d M Y') }}</b>; setelah itu bisnis turun ke paket bawaan.
                @else
                    Paket <b>{{ $bannerEnt->planName() }}</b> berakhir <b>{{ $bannerEnt->endsAt()->timezone($tz)->translatedFormat('d M Y') }}</b>. Perpanjang agar fitur tidak terkunci.
                @endif
            </div>
            <a href="{{ route('subscription') }}" wire:navigate class="btn btn-primary !py-1.5 !px-3"><i class="fa-solid fa-crown"></i>Perpanjang</a>
        </div>
    </div>
@endif
