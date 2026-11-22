<?php

use App\Enums\Feature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] #[Title('Langganan')] class extends Component
{
    private function business()
    {
        return auth()->user()->activeBusiness();
    }

    #[Computed]
    public function plans()
    {
        $current = $this->business()->entitlements()->plan;

        // Paket nonaktif tidak ditawarkan, kecuali paket yang sedang dipakai.
        return Plan::query()->forType($this->business()->type())
            ->where(fn ($q) => $q->where('is_active', true)->when($current, fn ($q) => $q->orWhere('id', $current->id)))
            ->get();
    }

    /** Tautan WhatsApp ke tim Pabalu dengan pesan berisi nama bisnis & paket pilihan. */
    public function whatsappLink(Plan $plan): ?string
    {
        $number = preg_replace('/\D/', '', (string) config('app.sales_whatsapp'));

        if ($number === '') {
            return null;
        }

        $text = "Halo tim Pabalu, saya ingin berlangganan paket {$plan->name} untuk bisnis \"{$this->business()->name}\" (".auth()->user()->email.').';

        return 'https://wa.me/'.$number.'?text='.rawurlencode($text);
    }
}; ?>

@php
    $business = auth()->user()->activeBusiness();
    $ent = $business->entitlements();
    $tz = $business->timezone;
    $usage = [
        ['Outlet aktif', 'fa-shop', $ent->activeOutletCount(), $ent->maxOutlets()],
        ['Pengguna aktif', 'fa-user-group', $ent->activeUserCount(), $ent->maxUsers()],
    ];
@endphp

<div class="flex flex-col gap-5">
    {{-- Paket saat ini --}}
    <div class="card animate-fadeUp">
        <div class="card-body grid gap-5 md:grid-cols-[1.2fr_1fr]">
            <div class="flex items-start gap-4">
                <span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl a-grad text-white"><i class="fa-solid fa-crown text-lg"></i></span>
                <div>
                    <div class="text-[12px] text-pb-muted">Paket saat ini</div>
                    <div class="font-display text-2xl font-bold text-pb-text">{{ $ent->planName() }}</div>
                    <div class="text-[12.5px] mt-1">
                        @if ($ent->inGracePeriod())
                            <span class="badge badge-amber">Masa tenggang</span>
                            Berakhir {{ $ent->endsAt()->timezone($tz)->translatedFormat('d M Y') }} · turun ke paket bawaan pada {{ $ent->subscription->graceEndsAt()->timezone($tz)->translatedFormat('d M Y') }}
                        @elseif ($ent->endsAt())
                            Berlaku sampai <b>{{ $ent->endsAt()->timezone($tz)->translatedFormat('d M Y') }}</b>
                            @if ($ent->subscription?->billing_cycle) · {{ Subscription::CYCLES[$ent->subscription->billing_cycle] }} @endif
                        @else
                            <span class="text-pb-muted">Tanpa batas waktu</span>
                        @endif
                    </div>
                    @if ($ent->subscription?->notes)
                        <div class="text-[11.5px] text-pb-muted mt-1">{{ $ent->subscription->notes }}</div>
                    @endif
                </div>
            </div>
            <div class="flex flex-col gap-3">
                @foreach ($usage as [$label, $icon, $used, $max])
                    @php $percent = $max ? min(100, round($used / $max * 100)) : 0; @endphp
                    <div>
                        <div class="flex justify-between text-[12.5px] mb-1">
                            <span><i class="fa-solid {{ $icon }} text-pb-muted w-4"></i> {{ $label }}</span>
                            <b>{{ $used }} / {{ $max ?? '∞' }}</b>
                        </div>
                        <div class="h-2 rounded-full bg-pb-surface2 overflow-hidden">
                            <div class="h-full rounded-full a-grad" style="width: {{ $max ? $percent : 8 }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Pilihan paket --}}
    <div>
        <div class="font-display text-lg font-bold text-pb-text">Pilih paket sesuai skala usahamu</div>
        <p class="text-[12.5px] text-pb-muted">Pembayaran saat ini diproses manual oleh tim Pabalu; paket aktif setelah pembayaran diverifikasi. Data tidak pernah dihapus saat berganti paket.</p>
    </div>

    <div class="grid gap-4 pt-2 sm:grid-cols-2 xl:grid-cols-5">
        @foreach ($this->plans as $plan)
            @php $isCurrent = $ent->plan?->is($plan); $wa = $this->whatsappLink($plan); @endphp
            <div wire:key="plan-{{ $plan->id }}" @class(['card animate-fadeUp flex flex-col relative', 'a-border !border-2' => $plan->is_featured || $isCurrent])>
                @if ($plan->is_featured)
                    <div class="absolute -top-3 left-1/2 -translate-x-1/2 badge a-bg text-white whitespace-nowrap"><i class="fa-solid fa-star mr-1"></i>Paket Unggulan</div>
                @endif
                <div class="card-body flex flex-col gap-3 flex-1">
                    <div>
                        <div class="font-display text-lg font-bold text-pb-text">{{ $plan->name }}</div>
                        <div class="text-[11.5px] text-pb-muted min-h-[32px]">{{ $plan->tagline }}</div>
                    </div>
                    <div>
                        @if ($plan->custom_pricing)
                            <div class="font-display text-xl font-bold a-text">Harga sesuai kebutuhan</div>
                        @else
                            <div class="font-display text-2xl font-bold a-text">{{ $plan->price_monthly ? Money::format($plan->price_monthly) : 'Rp0' }}<span class="text-[12px] text-pb-muted font-normal">/bulan</span></div>
                            @if ($plan->price_yearly)<div class="text-[11.5px] text-pb-muted">atau {{ Money::format($plan->price_yearly) }}/tahun</div>@endif
                        @endif
                    </div>
                    <ul class="text-[12.5px] flex flex-col gap-1.5">
                        <li><i class="fa-solid fa-circle-check a-text w-4"></i> {{ $plan->max_outlets ? $plan->max_outlets.' outlet' : 'Outlet tak terbatas' }}</li>
                        <li><i class="fa-solid fa-circle-check a-text w-4"></i> {{ $plan->max_users ? $plan->max_users.' pengguna' : 'Pengguna tak terbatas' }}</li>
                        <li><i class="fa-solid fa-circle-check a-text w-4"></i> Kasir web & Android, cetak struk</li>
                        @foreach ($business->type()->features() as $feature)
                            @if ($plan->includes($feature))
                                <li><i class="fa-solid fa-circle-check a-text w-4"></i> {{ $feature->label() }}</li>
                            @else
                                <li class="text-pb-muted opacity-70"><i class="fa-solid fa-circle-minus w-4"></i> {{ $feature->label() }}</li>
                            @endif
                        @endforeach
                    </ul>
                    <div class="mt-auto pt-2">
                        @if ($isCurrent)
                            <div class="btn btn-secondary w-full justify-center pointer-events-none"><i class="fa-solid fa-check"></i>Paket Anda</div>
                        @elseif ($plan->is_default)
                            <p class="text-[11.5px] text-pb-muted text-center">Paket bawaan saat langganan berakhir.</p>
                        @elseif ($wa)
                            <a href="{{ $wa }}" target="_blank" rel="noopener" class="btn btn-primary w-full justify-center"><i class="fa-brands fa-whatsapp"></i>{{ $plan->custom_pricing ? 'Hubungi Kami' : 'Pilih Paket' }}</a>
                        @else
                            <p class="text-[11.5px] text-pb-muted text-center">Hubungi tim Pabalu untuk berlangganan paket ini.</p>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
