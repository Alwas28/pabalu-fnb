<?php

use App\Enums\Feature;
use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\AdminActivity;
use App\Models\Business;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Admin\PlatformAdmin;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

new #[Layout('layouts.admin')] class extends Component
{
    public Business $business;

    /** Alasan menangguhkan bisnis / menonaktifkan akun. */
    public string $reason = '';

    public ?int $targetUserId = null;

    // Form ganti paket langganan
    public string $planId = '';
    public string $billingCycle = '';
    public string $endsAt = '';
    /** @var list<string> */
    public array $extraFeatures = [];
    public string $maxOutletsOverride = '';
    public string $maxUsersOverride = '';
    public string $planNotes = '';

    // Form payment gateway (diaktifkan super admin sesuai paket)
    public bool $gatewayEnabled = false;
    public string $gatewayProvider = '';
    public bool $gatewaySandbox = true;
    public string $gatewayServerKey = '';
    public string $gatewayClientKey = '';

    public function mount(Business $business): void
    {
        $this->business = $business;
    }

    public function rendering($view): void
    {
        $view->title($this->business->name);
    }

    /** @return array{orders: int, revenue: int, orders_all: int} */
    #[Computed]
    public function stats(): array
    {
        $paid = $this->business->orders()->reorder()
            ->where('status', '!=', OrderStatus::Cancelled)
            ->where('payment_status', '!=', PaymentStatus::Pending);

        $row = (clone $paid)->where('placed_at', '>=', now()->subDays(30))
            ->selectRaw('count(*) as orders, coalesce(sum(total - refunded_amount), 0) as revenue')->first();

        return ['orders' => (int) $row->orders, 'revenue' => (int) $row->revenue, 'orders_all' => (clone $paid)->count()];
    }

    #[Computed]
    public function outlets()
    {
        return $this->business->outlets()->withCount('posDevices')->get();
    }

    #[Computed]
    public function members()
    {
        return $this->business->memberships()->with('user')->get()->sortBy(fn ($m) => [$m->role->value !== 'owner', $m->user?->name])->values();
    }

    #[Computed]
    public function activities()
    {
        $userIds = $this->business->memberships()->pluck('user_id');

        return AdminActivity::with('user')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('subject_type', $this->business->getMorphClass())->where('subject_id', $this->business->id))
                ->orWhere(fn ($q) => $q->where('subject_type', (new User)->getMorphClass())->whereIn('subject_id', $userIds)))
            ->latest('created_at')->latest('id')->limit(10)->get();
    }

    #[Computed]
    public function plans()
    {
        return Plan::query()->forType($this->business->type())->get();
    }

    public function openPlan(): void
    {
        $subscription = $this->business->subscription;

        $this->resetValidation();
        $this->planId = (string) ($subscription?->requested_plan_id ?? $subscription?->plan_id ?? $this->business->entitlements()->plan?->id ?? '');
        $this->billingCycle = (string) ($subscription?->requested_plan_id ? $subscription->requested_billing_cycle : $subscription?->billing_cycle);
        $this->endsAt = (string) $subscription?->ends_at?->timezone($this->business->timezone)->toDateString();
        $this->extraFeatures = $subscription?->extra_features ?? [];
        $this->maxOutletsOverride = (string) $subscription?->max_outlets_override;
        $this->maxUsersOverride = (string) $subscription?->max_users_override;
        $this->planNotes = (string) $subscription?->notes;

        // Permintaan owner: tanggal berakhir mengikuti siklus yang diminta.
        if ($subscription?->requested_plan_id && $this->billingCycle !== '') {
            $this->updatedBillingCycle($this->billingCycle);
        }

        $this->dispatch('open-modal', name: 'business-plan');
    }

    /** Pilih paket: isi otomatis tanggal berakhir sesuai siklus tagihan. */
    public function updatedBillingCycle(string $cycle): void
    {
        $this->endsAt = match ($cycle) {
            'monthly' => now($this->business->timezone)->addMonthNoOverflow()->toDateString(),
            'yearly' => now($this->business->timezone)->addYearNoOverflow()->toDateString(),
            default => $this->endsAt,
        };
    }

    public function savePlan(PlatformAdmin $admin): void
    {
        $result = $admin->assignPlan($this->business, [
            'plan_id' => $this->planId,
            'billing_cycle' => $this->billingCycle ?: null,
            'ends_at' => $this->endsAt ?: null,
            'extra_features' => $this->extraFeatures,
            'max_outlets_override' => $this->maxOutletsOverride === '' ? null : $this->maxOutletsOverride,
            'max_users_override' => $this->maxUsersOverride === '' ? null : $this->maxUsersOverride,
            'notes' => $this->planNotes ?: null,
        ]);

        $this->business->refresh()->forgetEntitlements();
        unset($this->outlets, $this->members, $this->activities);

        $extra = collect(['outlets' => 'outlet', 'users' => 'pengguna'])
            ->filter(fn ($label, $key) => $result[$key] > 0)
            ->map(fn ($label, $key) => $result[$key].' '.$label)->join(' & ');

        $this->dispatch('close-modal', name: 'business-plan');
        $this->dispatch('toast', type: 'success', message: 'Paket diganti ke '.$this->business->entitlements()->planName().($extra ? ". {$extra} dinonaktifkan karena melebihi kuota." : ''));
    }

    public function openGateway(): void
    {
        $this->resetValidation();
        $this->reset('gatewayServerKey', 'gatewayClientKey');
        $this->gatewayEnabled = $this->business->payment_gateway_enabled;
        $this->gatewayProvider = (string) $this->business->payment_gateway_provider?->value;
        $this->gatewaySandbox = $this->business->payment_gateway_sandbox;
        $this->dispatch('open-modal', name: 'business-gateway');
    }

    public function saveGateway(PlatformAdmin $admin): void
    {
        $admin->saveGateway($this->business, [
            'enabled' => $this->gatewayEnabled,
            'provider' => $this->gatewayProvider ?: null,
            'sandbox' => $this->gatewaySandbox,
            'server_key' => $this->gatewayServerKey ?: null,
            'client_key' => $this->gatewayClientKey ?: null,
        ]);

        $this->reset('gatewayServerKey', 'gatewayClientKey');
        $this->business->refresh();
        unset($this->activities);
        $this->dispatch('close-modal', name: 'business-gateway');
        $this->dispatch('toast', type: 'success', message: $this->business->paymentGatewayActive() ? 'Payment gateway diaktifkan' : 'Pengaturan payment gateway disimpan');
    }

    #[On('business-suspend-open')]
    public function openSuspend(): void
    {
        $this->reset('reason', 'targetUserId');
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'admin-reason');
    }

    public function openDeactivate(int $userId): void
    {
        $this->reset('reason');
        $this->resetValidation();
        $this->targetUserId = $this->memberUser($userId)->id;
        $this->dispatch('open-modal', name: 'admin-reason');
    }

    public function confirm(PlatformAdmin $admin): void
    {
        $this->resetValidation();

        if ($this->targetUserId) {
            $user = $this->memberUser($this->targetUserId);
            $admin->deactivateUser($user, $this->reason);
            $message = "Akun {$user->name} dinonaktifkan";
        } else {
            $admin->suspendBusiness($this->business, $this->reason);
            $message = "{$this->business->name} ditangguhkan";
        }

        $this->dispatch('close-modal', name: 'admin-reason');
        $this->dispatch('toast', type: 'success', message: $message);
        $this->business->refresh();
        unset($this->members, $this->activities);
    }

    #[On('business-reactivate')]
    public function reactivate(): void
    {
        $admin = app(PlatformAdmin::class);
        $admin->reactivateBusiness($this->business);
        $this->business->refresh();
        unset($this->activities);
        $this->dispatch('toast', type: 'success', message: "{$this->business->name} aktif kembali");
    }

    public function activateUser(int $userId, PlatformAdmin $admin): void
    {
        $user = $this->memberUser($userId);
        $admin->activateUser($user);
        unset($this->members, $this->activities);
        $this->dispatch('toast', type: 'success', message: "Akun {$user->name} aktif kembali");
    }

    public function sendReset(int $userId, PlatformAdmin $admin): void
    {
        $user = $this->memberUser($userId);
        $this->dispatch('toast', type: 'info', message: $admin->sendPasswordReset($user));
    }

    private function memberUser(int $userId): User
    {
        $membership = $this->business->memberships()->where('user_id', $userId)->first();
        abort_unless($membership?->user, 404);

        return $membership->user;
    }
}; ?>

@php $tz = config('app.admin_timezone'); $s = $this->stats; @endphp

<x-slot name="actions">
    {{-- Tombol di slot header berada di luar komponen Livewire: panggil lewat event, bukan wire:click. --}}
    @if ($business->isSuspended())
        <button type="button" x-data x-on:click="confirm(@js('Aktifkan kembali '.$business->name.'? Semua anggotanya bisa memakai aplikasi lagi.')) && Livewire.dispatch('business-reactivate')" class="btn btn-primary !px-3 sm:!px-[18px]">
            <i class="fa-solid fa-play"></i><span class="hidden sm:inline">Aktifkan Bisnis</span>
        </button>
    @else
        <button type="button" x-data x-on:click="Livewire.dispatch('business-suspend-open')" class="btn btn-secondary !px-3 sm:!px-[18px]" style="color:#f87171">
            <i class="fa-solid fa-ban"></i><span class="hidden sm:inline">Tangguhkan Bisnis</span>
        </button>
    @endif
</x-slot>

<div class="flex flex-col gap-5">
    <div class="flex items-center gap-2 text-[12.5px] text-pb-muted -mb-1">
        <a href="{{ route('admin.businesses.index') }}" wire:navigate class="link"><i class="fa-solid fa-arrow-left mr-1"></i>Bisnis</a>
        <span>/</span><span>{{ $business->name }}</span>
    </div>

    @if ($business->isSuspended())
        <div class="card animate-fadeUp">
            <div class="card-body flex gap-3 items-start text-[13px]">
                <i class="fa-solid fa-ban mt-0.5" style="color:#f87171"></i>
                <div>
                    <div class="font-semibold">Ditangguhkan sejak {{ $business->suspended_at->timezone($tz)->format('d/m/Y H:i') }}</div>
                    <div class="text-pb-muted">Alasan: {{ $business->suspension_reason }}. Semua anggota tidak bisa masuk ke bisnis ini maupun aplikasi kasir.</div>
                </div>
            </div>
        </div>
    @endif

    <div class="stat-grid">
        <div class="stat-card animate-fadeUp"><div class="min-w-0 flex flex-col gap-1"><div class="stat-num">{{ $this->outlets->count() }}</div><div class="stat-label">Outlet</div></div></div>
        <div class="stat-card animate-fadeUp d1"><div class="min-w-0 flex flex-col gap-1"><div class="stat-num">{{ $this->members->count() }}</div><div class="stat-label">Anggota tim</div></div></div>
        <div class="stat-card animate-fadeUp d2"><div class="min-w-0 flex flex-col gap-1"><div class="stat-num whitespace-nowrap !text-[22px]">{{ Money::format($s['revenue']) }}</div><div class="stat-label">Penjualan 30 hari · {{ $s['orders'] }} pesanan</div></div></div>
        <div class="stat-card animate-fadeUp d3"><div class="min-w-0 flex flex-col gap-1"><div class="stat-num">{{ number_format($s['orders_all'], 0, ',', '.') }}</div><div class="stat-label">Total pesanan lunas</div></div></div>
    </div>


    @php $ent = $business->entitlements(); $sub = $ent->subscription; @endphp
    <div class="card animate-fadeUp">
        <div class="card-header flex-wrap gap-3">
            <div class="card-title"><i class="fa-solid fa-crown"></i>Paket Langganan</div>
            <button type="button" wire:click="openPlan" class="btn btn-secondary !py-1.5 !px-3"><i class="fa-solid fa-pen"></i>Ganti Paket</button>
        </div>
        <div class="card-body grid gap-4 sm:grid-cols-4 text-[13px]">
            <div>
                <div class="text-[11.5px] text-pb-muted">Paket</div>
                <div class="font-display text-lg font-bold">{{ $ent->planName() }}</div>
                @if ($ent->inGracePeriod())
                    <span class="badge badge-amber">Masa tenggang s.d. {{ $sub->graceEndsAt()->timezone($tz)->format('d/m/Y') }}</span>
                @endif
            </div>
            <div>
                <div class="text-[11.5px] text-pb-muted">Berlaku sampai</div>
                <div class="font-semibold">{{ $ent->endsAt()?->timezone($tz)->format('d/m/Y') ?? 'Tanpa batas' }}</div>
                @if ($sub?->billing_cycle)<div class="text-[11.5px] text-pb-muted">{{ Subscription::CYCLES[$sub->billing_cycle] }}</div>@endif
            </div>
            <div>
                <div class="text-[11.5px] text-pb-muted">Outlet aktif</div>
                <div class="font-semibold">{{ $ent->activeOutletCount() }} / {{ $ent->maxOutlets() ?? '∞' }}</div>
            </div>
            <div>
                <div class="text-[11.5px] text-pb-muted">Pengguna aktif</div>
                <div class="font-semibold">{{ $ent->activeUserCount() }} / {{ $ent->maxUsers() ?? '∞' }}</div>
            </div>
            @php $request = $business->subscription?->requestedPlan; @endphp
            @if ($request)
                <div class="sm:col-span-4 rounded-xl a-bg-lt px-3 py-2.5 text-[12.5px] flex flex-wrap items-center gap-2">
                    <i class="fa-solid fa-hourglass-half a-text"></i>
                    <span class="flex-1">Owner meminta paket <b>{{ $request->name }}</b>{{ $business->subscription->requested_billing_cycle ? ' ('.Subscription::CYCLES[$business->subscription->requested_billing_cycle].')' : '' }}
                        sejak {{ $business->subscription->requested_at->timezone($tz)->format('d/m/Y H:i') }}. Aktifkan lewat <b>Ganti Paket</b> setelah pembayaran diverifikasi.</span>
                </div>
            @endif
            @if ($sub?->notes || $sub?->extra_features)
                <div class="sm:col-span-4 text-[12px] text-pb-muted">
                    @if ($sub->extra_features)<div><b>Fitur tambahan:</b> {{ collect(Feature::fromValues($sub->extra_features))->map->label()->join(', ') }}</div>@endif
                    @if ($sub->notes)<div><b>Catatan:</b> {{ $sub->notes }}</div>@endif
                </div>
            @endif
        </div>
    </div>

    @php $gatewayIncluded = $ent->has(\App\Enums\Feature::PaymentGateway); @endphp
    <div class="card animate-fadeUp">
        <div class="card-header flex-wrap gap-3">
            <div class="card-title"><i class="fa-solid fa-plug"></i>Payment Gateway</div>
            <div class="flex items-center gap-2">
                <span class="badge {{ $business->paymentGatewayActive() ? 'badge-green' : 'badge-gray' }}">{{ $business->paymentGatewayActive() ? 'Aktif' : 'Nonaktif' }}</span>
                <button type="button" wire:click="openGateway" class="btn btn-secondary !py-1.5 !px-3"><i class="fa-solid fa-gear"></i>Atur</button>
            </div>
        </div>
        <div class="card-body text-[12.5px] flex flex-wrap gap-x-6 gap-y-1">
            @if ($business->paymentGatewayActive())
                <span><span class="text-pb-muted">Provider:</span> <b>{{ $business->payment_gateway_provider->label() }}</b></span>
                <span><span class="text-pb-muted">Mode:</span> <b>{{ $business->payment_gateway_sandbox ? 'Sandbox' : 'Produksi' }}</b></span>
            @endif
            @if ($gatewayIncluded)
                <span class="text-pb-muted">Paket {{ $ent->planName() }} memuat Payment gateway.</span>
            @else
                <span class="text-pb-muted"><i class="fa-solid fa-lock mr-1"></i>Paket {{ $ent->planName() }} tidak memuat Payment gateway — ganti paket atau tambahkan sebagai fitur tambahan agar bisa diaktifkan.</span>
            @endif
        </div>
    </div>

    <div class="card overflow-hidden animate-fadeUp">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-users"></i>Anggota &amp; Owner</div>
            <div class="text-[12px] text-pb-muted">{{ collect([$business->email, $business->phone, $business->timezone])->filter()->join(' · ') }}</div>
        </div>
        <div class="overflow-x-auto">
            <table class="tbl">
                <thead><tr><th>Nama</th><th>Role</th><th>Status akun</th><th></th></tr></thead>
                <tbody>
                    @foreach ($this->members as $member)
                        @php $user = $member->user; @endphp
                        <tr wire:key="mem-{{ $member->id }}">
                            <td class="td-main">{{ $user->name }}<div class="text-[11px] text-pb-muted font-normal">{{ $user->email }}</div></td>
                            <td>
                                <span class="badge {{ $member->role->value === 'owner' ? 'badge-amber' : 'badge-gray' }}">{{ $member->role->label() }}</span>
                                @unless ($member->is_active)<span class="badge badge-gray">Keanggotaan nonaktif</span>@endunless
                            </td>
                            <td>
                                @if ($user->isDeactivated())
                                    <span class="badge badge-red" title="{{ $user->deactivation_reason }}">Nonaktif</span>
                                    <div class="text-[11px] text-pb-muted mt-0.5">{{ $user->deactivation_reason }}</div>
                                @else
                                    <span class="badge badge-green">Aktif</span>
                                @endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <button type="button" wire:click="sendReset({{ $user->id }})" wire:confirm="Kirim link reset password ke {{ $user->email }}?" class="btn-ghost" title="Kirim link reset password"><i class="fa-solid fa-key"></i></button>
                                @if ($user->isDeactivated())
                                    <button type="button" wire:click="activateUser({{ $user->id }})" class="btn-ghost font-semibold">Aktifkan</button>
                                @elseif (! $user->isSuperAdmin())
                                    <button type="button" wire:click="openDeactivate({{ $user->id }})" class="btn-ghost font-semibold" style="color:#f87171">Nonaktifkan</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="two-col">
        <div class="card overflow-hidden animate-fadeUp min-w-0">
            <div class="card-header"><div class="card-title"><i class="fa-solid fa-shop"></i>Outlet</div></div>
            <div class="overflow-x-auto">
                <table class="tbl">
                    <thead><tr><th>Outlet</th><th>Status</th><th>Kasir offline</th></tr></thead>
                    <tbody>
                        @forelse ($this->outlets as $outlet)
                            <tr wire:key="out-{{ $outlet->id }}">
                                <td class="td-main">{{ $outlet->name }}<div class="text-[11px] text-pb-muted font-normal">{{ $outlet->code }} · {{ $outlet->address }}</div></td>
                                <td><span class="badge {{ $outlet->is_active ? 'badge-green' : 'badge-gray' }}">{{ $outlet->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                <td class="text-[12.5px]">{{ $outlet->offline_enabled ? 'Aktif · '.$outlet->pos_devices_count.' perangkat' : 'Tidak' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center !py-8">Belum ada outlet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card overflow-hidden animate-fadeUp d1 min-w-0">
            <div class="card-header"><div class="card-title"><i class="fa-solid fa-clock-rotate-left"></i>Tindakan Super Admin</div></div>
            <div class="card-body flex flex-col gap-3">
                @forelse ($this->activities as $activity)
                    <div wire:key="act-{{ $activity->id }}" class="text-[13px]">
                        <span class="badge {{ $activity->actionBadge() }}">{{ $activity->actionLabel() }}</span>
                        <div class="font-medium mt-1">{{ $activity->label }}</div>
                        <div class="text-[11.5px] text-pb-muted">{{ $activity->user?->name ?? 'Sistem' }} · {{ $activity->created_at->timezone($tz)->format('d/m/Y H:i') }}{{ isset($activity->details['alasan']) ? ' · '.$activity->details['alasan'] : '' }}</div>
                    </div>
                @empty
                    <p class="text-[12.5px] text-pb-muted">Belum ada tindakan untuk bisnis ini.</p>
                @endforelse
            </div>
        </div>
    </div>

    <x-modal name="business-plan" maxWidth="2xl" focusable>
        <form wire:submit="savePlan">
            <div class="px-6 py-5 border-b border-pb-border">
                <div class="font-display text-base font-bold text-pb-text">Ganti Paket {{ $business->name }}</div>
                <div class="text-xs text-pb-muted mt-px">Aktifkan setelah pembayaran diverifikasi. Outlet & pengguna di atas kuota paket baru otomatis dinonaktifkan (data tetap utuh).</div>
            </div>
            <div class="px-6 py-5 grid gap-4 sm:grid-cols-2 max-h-[65vh] overflow-y-auto">
                <div class="sm:col-span-2">
                    <x-input-label for="planId" value="Paket" />
                    <select wire:model="planId" id="planId" class="f-input" required>
                        <option value="">Pilih paket…</option>
                        @foreach ($this->plans as $plan)
                            <option value="{{ $plan->id }}">{{ $plan->name }}{{ $plan->is_active ? '' : ' (nonaktif)' }} — {{ $plan->custom_pricing ? 'harga khusus' : Money::format($plan->price_monthly).'/bln' }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('plan_id')" class="mt-1.5" />
                </div>
                <div>
                    <x-input-label for="billingCycle" value="Siklus tagihan" />
                    <select wire:model.live="billingCycle" id="billingCycle" class="f-input">
                        <option value="">— (tanpa tagihan)</option>
                        @foreach (Subscription::CYCLES as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="endsAt" value="Berlaku sampai" />
                    <input type="date" wire:model="endsAt" id="endsAt" class="f-input">
                    <p class="f-hint">Kosongkan untuk tanpa batas waktu. Setelah lewat ada masa tenggang {{ Subscription::GRACE_DAYS }} hari, lalu turun ke paket bawaan.</p>
                    <x-input-error :messages="$errors->get('ends_at')" class="mt-1.5" />
                </div>
                <div>
                    <x-input-label for="maxOutletsOverride" value="Kuota outlet khusus (opsional)" />
                    <x-text-input wire:model="maxOutletsOverride" id="maxOutletsOverride" type="number" min="1" placeholder="Ikut paket" />
                    <x-input-error :messages="$errors->get('max_outlets_override')" class="mt-1.5" />
                </div>
                <div>
                    <x-input-label for="maxUsersOverride" value="Kuota pengguna khusus (opsional)" />
                    <x-text-input wire:model="maxUsersOverride" id="maxUsersOverride" type="number" min="1" placeholder="Ikut paket" />
                    <x-input-error :messages="$errors->get('max_users_override')" class="mt-1.5" />
                </div>
                <div class="sm:col-span-2">
                    <x-input-label value="Fitur tambahan di luar paket (opsional)" />
                    <div class="grid gap-1.5 sm:grid-cols-2 mt-1">
                        @foreach ($business->type()->features() as $feature)
                            <label class="inline-flex items-center gap-2 text-[12.5px] cursor-pointer">
                                <input type="checkbox" wire:model="extraFeatures" value="{{ $feature->value }}" class="f-check">
                                <i class="fa-solid {{ $feature->icon() }} text-pb-muted w-4"></i>{{ $feature->label() }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="sm:col-span-2">
                    <x-input-label for="planNotes" value="Catatan (opsional)" />
                    <x-text-input wire:model="planNotes" id="planNotes" maxlength="255" placeholder="mis. Transfer BCA 12/12, invoice #INV-001" />
                </div>
            </div>
            <div class="px-6 py-4 border-t border-pb-border flex justify-end gap-2.5">
                <x-secondary-button x-on:click="$dispatch('close')">Batal</x-secondary-button>
                <x-primary-button wire:loading.attr="disabled" wire:target="savePlan"><i class="fa-solid fa-check"></i>Simpan Paket</x-primary-button>
            </div>
        </form>
    </x-modal>

    <x-modal name="business-gateway" maxWidth="lg" focusable>
        <form wire:submit="saveGateway">
            <div class="px-6 py-5 border-b border-pb-border">
                <div class="font-display text-base font-bold text-pb-text">Payment Gateway {{ $business->name }}</div>
                <div class="text-xs text-pb-muted mt-px">Hanya bisa diaktifkan bila paket bisnis memuat Payment gateway. Kredensial disimpan terenkripsi.</div>
            </div>
            <div class="px-6 py-5 flex flex-col gap-4">
                <x-toggle wire:model.live="gatewayEnabled" label="Aktifkan payment gateway" icon="fa-bolt" />
                <x-input-error :messages="$errors->get('enabled')" />
                <div x-data x-show="$wire.gatewayEnabled" x-cloak class="flex flex-col gap-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label for="gatewayProvider" value="Provider" />
                            <select wire:model="gatewayProvider" id="gatewayProvider" class="f-input">
                                <option value="">Pilih provider…</option>
                                @foreach (PaymentGateway::cases() as $provider)
                                    <option value="{{ $provider->value }}">{{ $provider->label() }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('provider')" class="mt-1.5" />
                        </div>
                        <div class="flex items-end">
                            <x-toggle wire:model="gatewaySandbox" label="Mode sandbox" description="Untuk uji coba" />
                        </div>
                    </div>
                    @php $hasCredentials = ! empty($business->payment_gateway_credentials['server_key'] ?? null); @endphp
                    <div>
                        <x-input-label for="gatewayServerKey" value="Server key" />
                        <x-text-input wire:model="gatewayServerKey" id="gatewayServerKey" type="password" autocomplete="off"
                                      placeholder="{{ $hasCredentials ? '•••••••• (tersimpan — kosongkan bila tidak diubah)' : 'Masukkan server key' }}" />
                        <x-input-error :messages="$errors->get('server_key')" class="mt-1.5" />
                    </div>
                    <div>
                        <x-input-label for="gatewayClientKey" value="Client key (opsional)" />
                        <x-text-input wire:model="gatewayClientKey" id="gatewayClientKey" type="password" autocomplete="off"
                                      placeholder="{{ $hasCredentials ? 'Kosongkan bila tidak diubah' : 'Masukkan client key' }}" />
                    </div>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-pb-border flex justify-end gap-2.5">
                <x-secondary-button x-on:click="$dispatch('close')">Batal</x-secondary-button>
                <x-primary-button wire:loading.attr="disabled" wire:target="saveGateway"><i class="fa-solid fa-check"></i>Simpan</x-primary-button>
            </div>
        </form>
    </x-modal>

    <x-modal name="admin-reason" maxWidth="md" focusable>
        <form wire:submit="confirm">
            <div class="px-6 py-5 border-b border-pb-border font-display text-base font-bold text-pb-text">
                {{ $targetUserId ? 'Nonaktifkan akun' : 'Tangguhkan '.$business->name }}
            </div>
            <div class="px-6 py-5 flex flex-col gap-3">
                <p class="text-[13px] text-pb-muted">
                    @if ($targetUserId)
                        Akun ini langsung keluar dari web dan aplikasi kasir, dan tidak bisa login sampai diaktifkan kembali.
                    @else
                        Semua anggota bisnis ini (owner, admin, kasir) tidak bisa memakai web maupun aplikasi kasir sampai bisnis diaktifkan kembali. Data tetap tersimpan.
                    @endif
                </p>
                <div>
                    <x-input-label for="reason" value="Alasan" />
                    <x-text-input wire:model="reason" id="reason" placeholder="mis. tagihan langganan belum dibayar" required />
                    <x-input-error :messages="$errors->get('reason')" class="mt-1.5" />
                    <x-input-error :messages="$errors->get('user')" class="mt-1.5" />
                </div>
            </div>
            <div class="px-6 py-4 border-t border-pb-border flex justify-end gap-2.5">
                <x-secondary-button x-on:click="$dispatch('close')">Batal</x-secondary-button>
                <x-danger-button wire:loading.attr="disabled" wire:target="confirm"><i class="fa-solid fa-ban"></i>{{ $targetUserId ? 'Nonaktifkan' : 'Tangguhkan' }}</x-danger-button>
            </div>
        </form>
    </x-modal>
</div>
