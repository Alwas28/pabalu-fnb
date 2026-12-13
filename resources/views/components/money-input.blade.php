{{--
    Input nominal rupiah: tampil "Rp 25.000" (titik ribuan otomatis saat mengetik), tetapi properti
    Livewire tetap menerima angka polos ("25000", atau "" bila kosong). Pakai seperti wire:model biasa,
    termasuk modifier .live / .live.debounce.300ms. Set :negative="true" untuk nilai yang boleh minus.
--}}
@props(['prefix' => 'Rp', 'negative' => false, 'disabled' => false])

@php
    $model = $attributes->wire('model');
    $modifiers = $model->modifiers()->values();
    $live = $modifiers->contains('live') || $modifiers->contains('blur');
    $debounceIndex = $modifiers->search('debounce');
    $debounce = $debounceIndex === false ? 150 : (int) ($modifiers->get($debounceIndex + 1) ?? 150);
@endphp

<div class="relative" x-data="moneyInput(@js($model->value()), { live: @js($live), debounce: @js($debounce), negative: @js((bool) $negative) })">
    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-[12px] font-semibold text-pb-muted" x-text="@js($prefix)">{{ $prefix }}</span>
    <input type="text" inputmode="numeric" autocomplete="off" x-ref="input" x-effect="sync()" x-on:input="type($event)"
           @disabled($disabled) {{ $attributes->whereDoesntStartWith('wire:model')->merge(['class' => 'f-input !pl-10']) }}>
</div>
