<?php

use App\Support\Help\HelpAssistant;
use App\Support\Help\HelpCenter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public string $topic = '';

    #[Url(as: 'cari', except: '')]
    public string $search = '';

    public function mount(?string $topic = null): void
    {
        $topics = HelpCenter::for(auth()->user());

        if ($topic !== null) {
            abort_unless(isset($topics[$topic]), 404);
        }

        $this->topic = $topic ?? (string) array_key_first($topics);
    }

    /** @return array<string, array<string, mixed>> */
    #[Computed]
    public function topics(): array
    {
        return HelpCenter::for(auth()->user());
    }

    /** @return list<array<string, mixed>> */
    #[Computed]
    public function results(): array
    {
        return HelpCenter::search(auth()->user(), $this->search, 8);
    }

    public function rendering($view): void
    {
        $view->title('Panduan')->layoutData(['title' => 'Panduan', 'subtitle' => 'Cara memakai setiap fitur Pabalu F&B']);
    }
}; ?>

@php
    $topics = $this->topics;
    $current = $topics[$topic] ?? null;
    $searching = trim($search) !== '';
@endphp

<div class="grid gap-5 lg:grid-cols-[280px_1fr]">
    {{-- Daftar topik --}}
    <aside class="flex flex-col gap-3 lg:sticky lg:top-4 lg:self-start">
        <div class="relative">
            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-pb-muted text-[13px]"></i>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari panduan, mis. split payment"
                   class="f-input !pl-9" aria-label="Cari panduan">
        </div>

        <nav class="card p-1.5 flex flex-col">
            @foreach ($topics as $slug => $item)
                <a href="{{ route('help', $slug) }}" wire:navigate wire:key="topic-{{ $slug }}"
                   @class(['flex items-center gap-2.5 rounded-lg px-3 py-2 text-[13px]',
                           'a-bg-lt a-text font-semibold' => $slug === $topic && ! $searching,
                           'text-pb-sub hover:bg-pb-surface2' => $slug !== $topic || $searching])>
                    <i class="fa-solid {{ $item['icon'] }} w-4 text-center"></i>
                    <span class="flex-1">{{ $item['title'] }}</span>
                    @if ($item['locked'])
                        <i class="fa-solid fa-lock text-[10px] text-pb-muted" title="Belum termasuk paket"></i>
                    @endif
                </a>
            @endforeach
        </nav>

        @if (HelpAssistant::availableFor(auth()->user()))
            <button type="button" x-data x-on:click="$dispatch('help-assistant-open')" class="btn btn-secondary w-full">
                <i class="fa-solid fa-comments"></i> Tanya Asisten Pabalu
            </button>
        @endif
    </aside>

    {{-- Isi --}}
    <section class="min-w-0">
        @if ($searching)
            <div class="card animate-fadeUp">
                <div class="card-header"><div class="card-title"><i class="fa-solid fa-magnifying-glass"></i>Hasil pencarian "{{ $search }}"</div></div>
                <div class="card-body flex flex-col gap-2">
                    @forelse ($this->results as $result)
                        <a href="{{ route('help', $result['slug']) }}" wire:navigate class="flex items-start gap-3 rounded-xl border border-pb-border p-3 hover:bg-pb-surface2">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg a-bg-lt a-text"><i class="fa-solid {{ $result['icon'] }}"></i></span>
                            <span>
                                <span class="block font-semibold text-pb-text text-[13.5px]">{{ $result['title'] }}</span>
                                <span class="block text-[12.5px] text-pb-muted">{{ $result['summary'] }}</span>
                            </span>
                        </a>
                    @empty
                        <p class="text-[13px] text-pb-muted">Tidak ada panduan yang cocok. Coba kata lain{{ HelpAssistant::availableFor(auth()->user()) ? ', atau tanyakan ke Asisten Pabalu' : '' }}.</p>
                    @endforelse
                </div>
            </div>
        @elseif ($current)
            <article class="card animate-fadeUp">
                <div class="card-body">
                    <div class="flex items-start gap-3.5 mb-4">
                        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl a-grad text-white"><i class="fa-solid {{ $current['icon'] }}"></i></span>
                        <div>
                            <h2 class="font-display text-xl font-bold text-pb-text">{{ $current['title'] }}</h2>
                            <p class="text-[13px] text-pb-muted">{{ $current['summary'] }}</p>
                        </div>
                    </div>

                    @if ($current['locked'])
                        @php $planName = HelpCenter::planNameFor($current['feature'], auth()->user()); @endphp
                        <div class="mb-4 flex flex-wrap items-center gap-3 rounded-xl border border-pb-border bg-pb-surface2 p-3 text-[12.5px]">
                            <i class="fa-solid fa-lock a-text"></i>
                            <span class="flex-1">Fitur ini belum termasuk paket bisnis Anda{{ $planName ? '. Tersedia mulai paket '.$planName : '' }}.</span>
                            @can('subscription.manage')
                                <a href="{{ route('subscription') }}" wire:navigate class="btn btn-primary !py-1.5 !px-3">Lihat paket</a>
                            @endcan
                        </div>
                    @endif

                    <div class="help-content">
                        @include('help.topics.'.$topic)
                    </div>
                </div>
            </article>
        @endif
    </section>
</div>
