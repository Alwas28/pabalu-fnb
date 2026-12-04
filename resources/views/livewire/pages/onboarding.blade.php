<?php

use App\Enums\BusinessType;
use App\Enums\UserRole;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Plan;
use App\Support\Money;
use App\Support\Subscription\SubscriptionManager;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] #[Title('Mulai')] class extends Component
{
    #[Validate('required|string|max:120')]
    public string $businessName = '';

    #[Validate('nullable|string|max:32')]
    public string $phone = '';

    #[Validate('required|string|max:120')]
    public string $outletName = '';

    #[Validate('nullable|string|max:500')]
    public string $outletAddress = '';

    /** Paket pilihan owner; kosong = paket bawaan (Free). */
    public string $planId = '';

    public string $billingCycle = 'monthly';

    #[Computed]
    public function plans()
    {
        return Plan::query()->forType(BusinessType::Fnb)->where('is_active', true)->get();
    }

    public function mount(): void
    {
        $user = auth()->user();

        // Super admin mengelola aplikasi, tidak membuat bisnis.
        if ($user->isSuperAdmin()) {
            $this->redirectRoute('admin.dashboard', navigate: true);

            return;
        }

        // Sudah punya bisnis → tidak perlu onboarding.
        if ($user->hasBusiness()) {
            $this->redirectRoute('dashboard', navigate: true);

            return;
        }

        // Staf yang dinonaktifkan tidak boleh membuat bisnis baru dari akun yang sama.
        abort_if($user->memberships()->exists(), 403, \App\Http\Middleware\EnsureBusinessContext::DEACTIVATED_MESSAGE);

        // Akun Pabalu (SSO): outlet F&B dibuat di pabalu.id, lalu otomatis disiapkan di sini saat dibuka.
        if ($user->sso_id !== null && \App\Support\Auth\SsoAccounts::enabled()) {
            $this->redirect(\App\Support\Auth\SsoAccounts::outletSetupUrl());
        }
    }

    public function save(): void
    {
        $this->validate();
        $this->validate([
            'planId' => ['nullable', \Illuminate\Validation\Rule::in($this->plans->pluck('id')->map(fn ($id) => (string) $id)->all())],
            'billingCycle' => ['required', \Illuminate\Validation\Rule::in(['monthly', 'yearly'])],
        ]);

        $user = auth()->user();
        $plan = $this->plans->firstWhere('id', (int) $this->planId);

        // Onboarding hanya untuk akun yang belum pernah tergabung di bisnis mana pun.
        abort_if($user->memberships()->exists(), 403);

        $business = DB::transaction(function () use ($user, $plan) {
            $business = new Business([
                'name' => $this->businessName,
                'phone' => $this->phone ?: null,
            ]);
            $business->owner()->associate($user)->save();

            $outlet = $business->outlets()->create([
                'code' => 'OUT01',
                'name' => $this->outletName,
                'address' => $this->outletAddress ?: null,
            ]);

            BusinessUser::create([
                'business_id' => $business->id,
                'user_id' => $user->id,
                'role' => UserRole::Owner,
            ]);

            $user->forceFill([
                'current_business_id' => $business->id,
                'current_outlet_id' => $outlet->id,
            ])->save();

            // Paket berbayar dicatat sebagai permintaan; bisnis mulai di paket Free sampai pembayaran diverifikasi.
            if ($plan && ! $plan->is_default) {
                app(SubscriptionManager::class)->requestPlan($business, $plan, $this->billingCycle);
            }

            return $business;
        });

        $user->forgetMembership();

        if ($plan && ! $plan->is_default) {
            session()->flash('toast', "Bisnis {$business->name} siap! Permintaan paket {$plan->name} tercatat; selesaikan pembayaran agar paket aktif.");
            $this->redirectRoute('subscription', navigate: true);

            return;
        }

        $this->redirectRoute('dashboard', navigate: true);
    }
}; ?>

<div>
    <div class="mb-6">
        <span class="badge a-bg-lt a-text mb-3"><i class="fa-solid fa-store"></i>Langkah pertama</span>
        <h2 class="font-display text-2xl font-bold text-pb-text">Buat bisnis F&amp;B kamu</h2>
        <p class="text-[13px] text-pb-muted mt-1">
            Kamu akan menjadi <span class="text-pb-text font-semibold">Owner</span>. Pengaturan layanan, meja, dapur, pajak &amp; pembayaran bisa diubah nanti di menu Bisnis &amp; Outlet.
        </p>
    </div>

    <form wire:submit="save" class="flex flex-col gap-4">
        <div>
            <x-input-label for="businessName" value="Nama bisnis" />
            <x-text-input wire:model="businessName" id="businessName" placeholder="mis. Kopi Senja" required autofocus />
            <x-input-error :messages="$errors->get('businessName')" class="mt-1.5" />
        </div>

        <div>
            <x-input-label for="phone" value="No. telepon (opsional)" />
            <x-text-input wire:model="phone" id="phone" placeholder="08xx-xxxx-xxxx" />
            <x-input-error :messages="$errors->get('phone')" class="mt-1.5" />
        </div>

        <div class="tp-divider !mx-0"></div>

        <div>
            <x-input-label for="outletName" value="Nama outlet pertama" />
            <x-text-input wire:model="outletName" id="outletName" placeholder="mis. Outlet Kendari" required />
            <x-input-error :messages="$errors->get('outletName')" class="mt-1.5" />
        </div>

        <div>
            <x-input-label for="outletAddress" value="Alamat outlet (opsional)" />
            <textarea wire:model="outletAddress" id="outletAddress" rows="2" class="f-input resize-none" placeholder="Jalan, kota"></textarea>
            <x-input-error :messages="$errors->get('outletAddress')" class="mt-1.5" />
        </div>

        <div class="tp-divider !mx-0"></div>

        <div>
            <div class="flex items-center justify-between gap-2 mb-1.5">
                <x-input-label value="Pilih paket" class="!mb-0" />
                <div class="inline-flex rounded-lg border border-pb-border p-0.5 text-[11.5px]">
                    @foreach (['monthly' => 'Bulanan', 'yearly' => 'Tahunan'] as $cycle => $cycleLabel)
                        <button type="button" wire:click="$set('billingCycle', '{{ $cycle }}')" @class(['px-2.5 py-1 rounded-md font-semibold', 'a-bg text-white' => $billingCycle === $cycle, 'text-pb-muted' => $billingCycle !== $cycle])>{{ $cycleLabel }}</button>
                    @endforeach
                </div>
            </div>
            <div class="flex flex-col gap-2">
                @foreach ($this->plans as $plan)
                    @php
                        $selected = $planId === '' ? $plan->is_default : (int) $planId === $plan->id;
                        $yearly = $billingCycle === 'yearly' && $plan->price_yearly;
                    @endphp
                    <label wire:key="plan-{{ $plan->id }}" @class(['flex items-start gap-3 rounded-xl border p-3 cursor-pointer transition-colors', 'a-border a-bg-lt' => $selected, 'border-pb-border' => ! $selected])>
                        <input type="radio" name="planId" value="{{ $plan->is_default ? '' : $plan->id }}" wire:model.live="planId" class="mt-1" @checked($selected)>
                        <span class="flex-1 min-w-0">
                            <span class="flex flex-wrap items-center gap-x-2">
                                <span class="font-semibold text-pb-text text-[13.5px]">{{ $plan->name }}</span>
                                @if ($plan->is_featured)<span class="badge a-bg text-white !text-[10px]">Unggulan</span>@endif
                                <span class="ml-auto font-display font-bold a-text text-[13.5px] whitespace-nowrap">
                                    @if ($plan->custom_pricing)
                                        Hubungi kami
                                    @elseif ($plan->price_monthly === 0)
                                        Gratis
                                    @else
                                        {{ Money::format($yearly ? $plan->price_yearly : $plan->price_monthly) }}<span class="text-[11px] text-pb-muted font-normal">/{{ $yearly ? 'tahun' : 'bulan' }}</span>
                                    @endif
                                </span>
                            </span>
                            <span class="block text-[11.5px] text-pb-muted">
                                {{ $plan->max_outlets ? $plan->max_outlets.' outlet' : 'Outlet tak terbatas' }} ·
                                {{ $plan->max_users ? $plan->max_users.' pengguna' : 'Pengguna tak terbatas' }} ·
                                {{ count($plan->featureList()) }} fitur tambahan
                            </span>
                        </span>
                    </label>
                @endforeach
            </div>
            <p class="f-hint">
                Paket berbayar aktif setelah pembayaran diverifikasi tim Pabalu. Sambil menunggu, bisnismu langsung bisa dipakai dengan paket Free.
                Perbandingan lengkap fitur ada di menu <b>Langganan</b>.
            </p>
            <x-input-error :messages="$errors->get('planId')" class="mt-1.5" />
        </div>

        <x-primary-button class="w-full mt-1 py-2.5" wire:loading.attr="disabled">
            <i class="fa-solid fa-arrow-right"></i>Mulai Gunakan Pabalu
        </x-primary-button>
    </form>
</div>
