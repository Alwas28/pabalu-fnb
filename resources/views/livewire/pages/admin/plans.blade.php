<?php

use App\Enums\BusinessType;
use App\Enums\Feature;
use App\Models\Plan;
use App\Support\Admin\PlatformAdmin;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.admin')] #[Title('Paket Langganan')] class extends Component
{
    #[Url]
    public string $type = 'fnb';

    public ?int $editingId = null;

    public string $name = '';
    public string $code = '';
    public string $tagline = '';
    public string $priceMonthly = '0';
    public string $priceYearly = '';
    public bool $customPricing = false;
    public string $maxOutlets = '';
    public string $maxUsers = '';
    public string $sortOrder = '0';
    public bool $isDefault = false;
    public bool $isFeatured = false;
    public bool $isActive = true;
    /** @var list<string> */
    public array $features = [];

    public function businessType(): BusinessType
    {
        return BusinessType::tryFrom($this->type) ?? BusinessType::Fnb;
    }

    #[Computed]
    public function plans()
    {
        return Plan::query()->forType($this->businessType())->withCount('subscriptions')->get();
    }

    /** @return array<string, list<Feature>> */
    #[Computed]
    public function featureGroups(): array
    {
        return collect($this->businessType()->features())->groupBy(fn (Feature $f) => $f->group())->map->all()->all();
    }

    #[On('plan-create')]
    public function create(): void
    {
        $this->resetValidation();
        $this->reset('editingId', 'name', 'code', 'tagline', 'priceYearly', 'customPricing', 'maxOutlets', 'maxUsers', 'isDefault', 'isFeatured', 'features');
        $this->priceMonthly = '0';
        $this->isActive = true;
        $this->sortOrder = (string) (($this->plans->max('sort_order') ?? 0) + 10);
        $this->dispatch('open-modal', name: 'plan-form');
    }

    public function edit(int $id): void
    {
        $plan = Plan::findOrFail($id);

        $this->resetValidation();
        $this->editingId = $plan->id;
        $this->fill([
            'name' => $plan->name,
            'code' => $plan->code,
            'tagline' => (string) $plan->tagline,
            'priceMonthly' => (string) $plan->price_monthly,
            'priceYearly' => (string) $plan->price_yearly,
            'customPricing' => $plan->custom_pricing,
            'maxOutlets' => (string) $plan->max_outlets,
            'maxUsers' => (string) $plan->max_users,
            'sortOrder' => (string) $plan->sort_order,
            'isDefault' => $plan->is_default,
            'isFeatured' => $plan->is_featured,
            'isActive' => $plan->is_active,
            'features' => $plan->features ?? [],
        ]);
        $this->dispatch('open-modal', name: 'plan-form');
    }

    public function save(PlatformAdmin $admin): void
    {
        $plan = $admin->savePlan($this->editingId ? Plan::findOrFail($this->editingId) : null, [
            'business_type' => $this->businessType()->value,
            'name' => trim($this->name),
            'code' => trim($this->code),
            'tagline' => trim($this->tagline) ?: null,
            'price_monthly' => $this->priceMonthly === '' ? 0 : $this->priceMonthly,
            'price_yearly' => $this->priceYearly === '' ? null : $this->priceYearly,
            'custom_pricing' => $this->customPricing,
            'max_outlets' => $this->maxOutlets === '' ? null : $this->maxOutlets,
            'max_users' => $this->maxUsers === '' ? null : $this->maxUsers,
            'features' => $this->features,
            'is_default' => $this->isDefault,
            'is_featured' => $this->isFeatured,
            'is_active' => $this->isActive,
            'sort_order' => $this->sortOrder === '' ? 0 : $this->sortOrder,
        ]);

        $this->dispatch('close-modal', name: 'plan-form');
        unset($this->plans);
        $this->dispatch('toast', type: 'success', message: $this->editingId ? "Paket {$plan->name} diperbarui" : "Paket {$plan->name} ditambahkan");
    }

    public function delete(PlatformAdmin $admin, int $id): void
    {
        $plan = Plan::findOrFail($id);

        try {
            $admin->deletePlan($plan);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->dispatch('toast', type: 'error', message: collect($e->errors())->flatten()->first());

            return;
        }

        unset($this->plans);
        $this->dispatch('toast', type: 'success', message: "Paket {$plan->name} dihapus");
    }

    public function selectAll(string $group): void
    {
        $values = collect($this->featureGroups[$group] ?? [])->map->value->all();
        $allSelected = array_diff($values, $this->features) === [];

        $this->features = $allSelected
            ? array_values(array_diff($this->features, $values))
            : array_values(array_unique([...$this->features, ...$values]));
    }
}; ?>

<x-slot name="actions">
    {{-- Tombol di slot header berada di luar komponen Livewire: panggil lewat event, bukan wire:click. --}}
    <button type="button" x-data x-on:click="Livewire.dispatch('plan-create')" class="btn btn-primary !px-3 sm:!px-[18px]">
        <i class="fa-solid fa-plus"></i><span class="hidden sm:inline">Tambah Paket</span>
    </button>
</x-slot>

<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-center gap-3 -mb-1">
        <p class="text-[12.5px] text-pb-muted max-w-3xl flex-1">
            Paket per <b>jenis bisnis</b>. Fitur yang dicentang terbuka untuk owner pemakai paket; fitur lain terkunci (menu tampil dengan gembok).
            Mengubah fitur atau kuota langsung berlaku untuk semua bisnis pemakai paket. Kuota kosong = tak terbatas.
        </p>
        @if (count(BusinessType::cases()) > 1)
            <select wire:model.live="type" class="f-input !w-auto !py-1.5 !text-[12.5px]" aria-label="Jenis bisnis">
                @foreach (BusinessType::cases() as $businessType)
                    <option value="{{ $businessType->value }}">{{ $businessType->label() }}</option>
                @endforeach
            </select>
        @else
            <span class="chip">{{ $this->businessType()->label() }}</span>
        @endif
    </div>

    {{-- Kartu paket --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @forelse ($this->plans as $plan)
            <div wire:key="plan-{{ $plan->id }}" @class(['card animate-fadeUp flex flex-col', 'opacity-60' => ! $plan->is_active, 'a-border !border-2' => $plan->is_featured])>
                <div class="card-body flex flex-col gap-3 flex-1">
                    <div class="flex flex-wrap gap-1">
                        @if ($plan->is_default)<span class="badge badge-blue">Bawaan</span>@endif
                        @if ($plan->is_featured)<span class="badge badge-amber">Unggulan</span>@endif
                        @unless ($plan->is_active)<span class="badge badge-gray">Nonaktif</span>@endunless
                    </div>
                    <div>
                        <div class="font-display text-lg font-bold text-pb-text">{{ $plan->name }}</div>
                        <div class="text-[11.5px] text-pb-muted">{{ $plan->tagline }}</div>
                    </div>
                    <div>
                        @if ($plan->custom_pricing)
                            <div class="font-display text-xl font-bold a-text">Harga khusus</div>
                        @else
                            <div class="font-display text-xl font-bold a-text">{{ $plan->price_monthly ? Money::format($plan->price_monthly) : 'Rp0' }}<span class="text-[12px] text-pb-muted font-normal">/bulan</span></div>
                            @if ($plan->price_yearly)<div class="text-[11.5px] text-pb-muted">{{ Money::format($plan->price_yearly) }}/tahun</div>@endif
                        @endif
                    </div>
                    <div class="text-[12.5px] flex flex-col gap-1">
                        <div><i class="fa-solid fa-shop w-4 text-pb-muted"></i> {{ $plan->max_outlets ?? 'Tak terbatas' }} outlet</div>
                        <div><i class="fa-solid fa-user-group w-4 text-pb-muted"></i> {{ $plan->max_users ?? 'Tak terbatas' }} pengguna</div>
                        <div><i class="fa-solid fa-puzzle-piece w-4 text-pb-muted"></i> {{ count($plan->featureList()) }} fitur tambahan</div>
                        <div><i class="fa-solid fa-building w-4 text-pb-muted"></i> {{ $plan->subscriptions_count }} bisnis berlangganan</div>
                    </div>
                    <div class="flex gap-1.5 mt-auto pt-2">
                        <button type="button" wire:click="edit({{ $plan->id }})" class="btn btn-secondary !py-1.5 !px-3 flex-1"><i class="fa-solid fa-pen"></i>Ubah</button>
                        @unless ($plan->is_default)
                            <button type="button" wire:click="delete({{ $plan->id }})" wire:confirm="Hapus paket {{ $plan->name }}? Paket yang masih dipakai bisnis tidak bisa dihapus." class="btn btn-secondary !py-1.5 !px-3" style="color:#f87171" aria-label="Hapus"><i class="fa-solid fa-trash"></i></button>
                        @endunless
                    </div>
                </div>
            </div>
        @empty
            <div class="card sm:col-span-2 xl:col-span-5"><div class="card-body text-center text-pb-muted text-[13px]">Belum ada paket.</div></div>
        @endforelse
    </div>

    {{-- Matriks fitur --}}
    @if ($this->plans->isNotEmpty())
        <div class="card overflow-hidden animate-fadeUp d1">
            <div class="card-header"><div class="card-title"><i class="fa-solid fa-table-cells"></i>Matriks Fitur</div></div>
            <div class="overflow-x-auto">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Fitur</th>
                            @foreach ($this->plans as $plan)<th class="text-center">{{ $plan->name }}</th>@endforeach
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="td-main">Fitur inti <div class="text-[11px] text-pb-muted font-normal">Kasir web & Android, pesanan, menu & kategori, shift, cetak struk, karyawan sesuai kuota</div></td>
                            @foreach ($this->plans as $plan)<td class="text-center"><i class="fa-solid fa-check" style="color:#10b981"></i></td>@endforeach
                        </tr>
                        @foreach ($this->featureGroups as $group => $groupFeatures)
                            <tr><td colspan="{{ $this->plans->count() + 1 }}" class="!py-2 text-[11px] font-bold uppercase tracking-wide text-pb-muted">{{ $group }}</td></tr>
                            @foreach ($groupFeatures as $feature)
                                <tr>
                                    <td><i class="fa-solid {{ $feature->icon() }} w-4 text-pb-muted mr-1"></i>{{ $feature->label() }}</td>
                                    @foreach ($this->plans as $plan)
                                        <td class="text-center">
                                            @if ($plan->includes($feature))
                                                <i class="fa-solid fa-check" style="color:#10b981"></i>
                                            @else
                                                <i class="fa-solid fa-minus text-pb-muted"></i>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <x-modal name="plan-form" maxWidth="2xl" focusable>
        <form wire:submit="save">
            <div class="px-6 py-5 border-b border-pb-border">
                <div class="font-display text-base font-bold text-pb-text">{{ $editingId ? 'Ubah Paket' : 'Tambah Paket' }}</div>
                <div class="text-xs text-pb-muted mt-px">{{ $this->businessType()->label() }}</div>
            </div>
            <div class="px-6 py-5 grid gap-4 sm:grid-cols-2 max-h-[68vh] overflow-y-auto">
                <div>
                    <x-input-label for="planName" value="Nama paket" />
                    <x-text-input wire:model="name" id="planName" maxlength="60" required placeholder="mis. Business" />
                    <x-input-error :messages="$errors->get('name')" class="mt-1.5" />
                </div>
                <div>
                    <x-input-label for="planCode" value="Kode" />
                    <x-text-input wire:model="code" id="planCode" maxlength="40" required placeholder="mis. business" />
                    <x-input-error :messages="$errors->get('code')" class="mt-1.5" />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label for="planTagline" value="Deskripsi singkat" />
                    <x-text-input wire:model="tagline" id="planTagline" maxlength="160" placeholder="mis. Untuk UMKM yang mulai berkembang." />
                    <x-input-error :messages="$errors->get('tagline')" class="mt-1.5" />
                </div>
                <div class="sm:col-span-2">
                    <x-toggle wire:model.live="customPricing" label="Harga berdasarkan kebutuhan" icon="fa-handshake" description="Harga tidak ditampilkan; owner diminta menghubungi tim Pabalu (mis. Enterprise)." />
                </div>
                @unless ($customPricing)
                    <div>
                        <x-input-label for="priceMonthly" value="Harga bulanan (Rp)" />
                        <x-text-input wire:model="priceMonthly" id="priceMonthly" type="number" min="0" required />
                        <x-input-error :messages="$errors->get('price_monthly')" class="mt-1.5" />
                    </div>
                    <div>
                        <x-input-label for="priceYearly" value="Harga tahunan (Rp, opsional)" />
                        <x-text-input wire:model="priceYearly" id="priceYearly" type="number" min="0" placeholder="Tidak tersedia" />
                        <x-input-error :messages="$errors->get('price_yearly')" class="mt-1.5" />
                    </div>
                @endunless
                <div>
                    <x-input-label for="maxOutlets" value="Maksimal outlet aktif" />
                    <x-text-input wire:model="maxOutlets" id="maxOutlets" type="number" min="1" placeholder="Tak terbatas" />
                    <x-input-error :messages="$errors->get('max_outlets')" class="mt-1.5" />
                </div>
                <div>
                    <x-input-label for="maxUsers" value="Maksimal pengguna aktif (termasuk owner)" />
                    <x-text-input wire:model="maxUsers" id="maxUsers" type="number" min="1" placeholder="Tak terbatas" />
                    <x-input-error :messages="$errors->get('max_users')" class="mt-1.5" />
                </div>
                <div>
                    <x-input-label for="sortOrder" value="Urutan tampil" />
                    <x-text-input wire:model="sortOrder" id="sortOrder" type="number" min="0" />
                    <x-input-error :messages="$errors->get('sort_order')" class="mt-1.5" />
                </div>
                <div class="flex flex-col gap-2 justify-end">
                    <label class="inline-flex items-center gap-2 text-[13px] cursor-pointer"><input type="checkbox" wire:model="isActive" class="f-check">Aktif (ditawarkan ke owner)</label>
                    <label class="inline-flex items-center gap-2 text-[13px] cursor-pointer"><input type="checkbox" wire:model="isFeatured" class="f-check">Tandai sebagai paket unggulan</label>
                    <label class="inline-flex items-center gap-2 text-[13px] cursor-pointer"><input type="checkbox" wire:model="isDefault" class="f-check">Paket bawaan (bisnis baru & yang habis masa berlakunya)</label>
                    <x-input-error :messages="$errors->get('is_default')" />
                    <x-input-error :messages="$errors->get('is_active')" />
                </div>

                <div class="sm:col-span-2 flex flex-col gap-3">
                    <div class="f-label !mb-0">Fitur yang terbuka</div>
                    @foreach ($this->featureGroups as $group => $groupFeatures)
                        <div wire:key="fg-{{ $loop->index }}">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="text-[11px] font-bold uppercase tracking-wide text-pb-muted">{{ $group }}</span>
                                <button type="button" wire:click="selectAll(@js($group))" class="btn-ghost !text-[11px] !py-0.5">Pilih / hapus semua</button>
                            </div>
                            <div class="grid gap-1.5 sm:grid-cols-2">
                                @foreach ($groupFeatures as $feature)
                                    <label class="inline-flex items-center gap-2 text-[12.5px] cursor-pointer">
                                        <input type="checkbox" wire:model="features" value="{{ $feature->value }}" class="f-check">
                                        <i class="fa-solid {{ $feature->icon() }} text-pb-muted w-4"></i>{{ $feature->label() }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    <x-input-error :messages="$errors->get('features')" />
                </div>
            </div>
            <div class="px-6 py-4 border-t border-pb-border flex justify-end gap-2.5">
                <x-secondary-button x-on:click="$dispatch('close')">Batal</x-secondary-button>
                <x-primary-button wire:loading.attr="disabled" wire:target="save"><i class="fa-solid fa-check"></i>Simpan</x-primary-button>
            </div>
        </form>
    </x-modal>
</div>
