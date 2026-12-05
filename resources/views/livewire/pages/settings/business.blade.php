<?php

use App\Enums\Feature;
use App\Enums\Permission;
use App\Models\Business;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] #[Title('Bisnis & Outlet')] class extends Component
{
    // Profil bisnis
    public string $name = '';
    public string $phone = '';
    public string $email = '';
    public string $address = '';
    public string $timezone = 'Asia/Makassar';


    public const TIMEZONES = [
        'Asia/Jakarta' => 'WIB (Asia/Jakarta)',
        'Asia/Makassar' => 'WITA (Asia/Makassar)',
        'Asia/Jayapura' => 'WIT (Asia/Jayapura)',
    ];

    #[Computed]
    public function business(): Business
    {
        return auth()->user()->activeBusiness();
    }

    #[Computed]
    public function outlets()
    {
        return $this->business->outlets()->get();
    }

    /** Owner melihat status gateway; pengaktifan dilakukan tim Pabalu (super admin) sesuai paket langganan. */
    public function canManageGateway(): bool
    {
        return auth()->user()->hasPermission(Permission::ManagePaymentGateway);
    }

    public function mount(): void
    {
        $b = $this->business;

        $this->fill([
            'name' => $b->name,
            'phone' => (string) $b->phone,
            'email' => (string) $b->email,
            'address' => (string) $b->address,
            'timezone' => $b->timezone,
        ]);
    }

    public function saveProfile(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'timezone' => ['required', Rule::in(array_keys(self::TIMEZONES))],
        ]);

        $this->business->update(array_map(fn ($v) => $v === '' ? null : $v, $data));

        $this->dispatch('toast', type: 'success', message: 'Profil bisnis disimpan');
    }

}; ?>

<x-slot name="actions">
    @can('create', App\Models\Outlet::class)
        @if (\App\Support\Auth\SsoAccounts::outletsManagedByPabalu(auth()->user()))
            {{-- Outlet dibuat di pabalu.id (kuota paket dicek di sana), lalu kembali ke sini dalam keadaan aktif. --}}
            <a href="{{ \App\Support\Auth\SsoAccounts::outletSetupUrl() }}" class="btn btn-primary !px-3 sm:!px-[18px]">
            <i class="fa-solid fa-plus"></i><span class="hidden sm:inline">Tambah Outlet</span>
        </a>
        @elseif (auth()->user()->activeBusiness()->entitlements()->canAddOutlet())
            <a href="{{ route('settings.outlets.create') }}" wire:navigate class="btn btn-primary !px-3 sm:!px-[18px]">
            <i class="fa-solid fa-plus"></i><span class="hidden sm:inline">Tambah Outlet</span>
        </a>
        @else
            <x-locked-action label="Tambah Outlet" icon="fa-plus" title="Kuota outlet paket Anda sudah penuh — upgrade untuk menambah outlet" />
        @endif
    @endcan
</x-slot>

<div class="flex flex-col gap-5">
    {{-- ── Daftar outlet ── --}}
    <div class="card overflow-hidden animate-fadeUp">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-store"></i>Outlet</div>
            <span class="chip">{{ $this->outlets->count() }} Outlet</span>
        </div>
        <div class="overflow-x-auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Outlet</th>
                        <th>Layanan</th>
                        <th>Meja</th>
                        <th>Dapur</th>
                        <th>Pajak / Service</th>
                        <th>Pembayaran</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->outlets as $outlet)
                        <tr>
                            <td class="td-main">
                                {{ $outlet->name }}
                                <div class="text-[11px] text-pb-muted font-normal">{{ $outlet->code }}</div>
                            </td>
                            <td>
                                <div class="flex gap-1">
                                    @foreach ($outlet->service_types as $type)
                                        <span class="badge badge-blue">{{ $type->label() }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td>
                                @if ($outlet->usesTables())
                                    <span class="badge badge-green">Aktif</span>
                                @else
                                    <span class="badge badge-gray">Tidak</span>
                                @endif
                            </td>
                            <td><i class="fa-solid {{ $outlet->kitchen_mode->icon() }} mr-1"></i>{{ $outlet->usesKitchenDisplay() ? 'Layar' : 'Tiket' }}</td>
                            <td>
                                {{ $outlet->tax_enabled ? (float) $outlet->tax_rate.'%' : '—' }}
                                /
                                {{ $outlet->service_charge_enabled ? (float) $outlet->service_charge_rate.'%' : '—' }}
                            </td>
                            <td>{{ $outlet->payment_methods->count() }} metode</td>
                            <td>
                                <span class="badge {{ $outlet->is_active ? 'badge-green' : 'badge-gray' }}">{{ $outlet->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            </td>
                            <td class="text-right">
                                <a href="{{ route('settings.outlets.edit', $outlet) }}" wire:navigate class="btn-ghost font-semibold inline-flex items-center gap-1.5">
                                    <i class="fa-solid fa-sliders"></i>Atur
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center !py-8">Belum ada outlet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-2 items-start">
        {{-- ── Profil bisnis ── --}}
        <form wire:submit="saveProfile" class="card animate-fadeUp d1">
            <div class="card-header">
                <div class="card-title"><i class="fa-solid fa-building"></i>Profil Bisnis</div>
            </div>
            <div class="card-body flex flex-col gap-4">
                <div>
                    <x-input-label for="name" value="Nama bisnis" />
                    <x-text-input wire:model="name" id="name" required />
                    <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                </div>
                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <x-input-label for="phone" value="Telepon" />
                        <x-text-input wire:model="phone" id="phone" />
                        <x-input-error :messages="$errors->get('phone')" class="mt-1.5" />
                    </div>
                    <div>
                        <x-input-label for="email" value="Email bisnis" />
                        <x-text-input wire:model="email" id="email" type="email" />
                        <x-input-error :messages="$errors->get('email')" class="mt-1.5" />
                    </div>
                </div>
                <div>
                    <x-input-label for="address" value="Alamat" />
                    <textarea wire:model="address" id="address" rows="2" class="f-input resize-none"></textarea>
                    <x-input-error :messages="$errors->get('address')" class="mt-1.5" />
                </div>
                <div>
                    <x-input-label for="timezone" value="Zona waktu" />
                    <select wire:model="timezone" id="timezone" class="f-input">
                        @foreach ($this::TIMEZONES as $tz => $label)
                            <option value="{{ $tz }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('timezone')" class="mt-1.5" />
                </div>
                <div class="flex justify-end">
                    <x-primary-button wire:loading.attr="disabled" wire:target="saveProfile">
                        <i class="fa-solid fa-check"></i>Simpan Profil
                    </x-primary-button>
                </div>
            </div>
        </form>

        {{-- ── Payment gateway: status saja; diaktifkan tim Pabalu (super admin) sesuai paket ── --}}
        @if ($this->canManageGateway())
            @php $gatewayIncluded = $this->business->hasFeature(Feature::PaymentGateway); @endphp
            <div class="card animate-fadeUp d2">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-plug"></i>Payment Gateway</div>
                    <span class="badge {{ $this->business->paymentGatewayActive() ? 'badge-green' : 'badge-gray' }}">
                        {{ $this->business->paymentGatewayActive() ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>
                <div class="card-body flex flex-col gap-3 text-[12.5px]">
                    <p class="text-pb-sub">
                        Tanpa payment gateway, pembayaran non-tunai (QRIS, kartu, transfer, e-wallet) tetap bisa dicatat manual oleh kasir.
                    </p>
                    @if ($this->business->paymentGatewayActive())
                        <div class="flex flex-wrap gap-x-6 gap-y-1">
                            <span><span class="text-pb-muted">Provider:</span> <b>{{ $this->business->payment_gateway_provider->label() }}</b></span>
                            <span><span class="text-pb-muted">Mode:</span> <b>{{ $this->business->payment_gateway_sandbox ? 'Sandbox (uji coba)' : 'Produksi' }}</b></span>
                        </div>
                    @endif
                    @if (! $gatewayIncluded)
                        <x-plan-hint :feature="Feature::PaymentGateway" />
                    @elseif (! $this->business->paymentGatewayActive())
                        <p><i class="fa-solid fa-circle-info mr-1 a-text"></i>Paket Anda sudah memuat Payment gateway. Hubungi tim Pabalu untuk mengaktifkannya; tim kami akan memasang akun provider Anda.</p>
                    @else
                        <p class="text-pb-muted">Perubahan provider atau kredensial dilakukan oleh tim Pabalu.</p>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
