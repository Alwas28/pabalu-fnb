<?php

namespace App\Support\Subscription;

use App\Enums\Feature;
use App\Models\Business;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Support\Carbon;

/**
 * Hak sebuah bisnis berdasarkan paket langganannya: fitur yang terbuka dan kuota outlet/pengguna.
 *
 * - Tanpa langganan, atau masa berlaku + masa tenggang sudah habis → paket bawaan (Free).
 * - Selama masa tenggang, hak paket berbayar tetap berlaku (owner diberi pengingat).
 * - Bila tabel paket kosong (mis. belum dimigrasi), semua fitur terbuka agar bisnis tidak terkunci.
 */
class Entitlements
{
    /** @var list<Feature> */
    private array $features;

    public function __construct(
        public readonly Business $business,
        public readonly ?Plan $plan,
        public readonly ?Subscription $subscription,
    ) {
        $features = $plan === null
            ? Feature::cases()
            : [...$plan->featureList(), ...Feature::fromValues($subscription?->extra_features)];

        $allowed = $business->type()->features();
        $this->features = array_values(array_filter(Feature::cases(), fn (Feature $f) => in_array($f, $features, true) && in_array($f, $allowed, true)));
    }

    public static function for(Business $business): self
    {
        $subscription = $business->subscription;

        if ($subscription !== null && ! $subscription->isExpired() && $subscription->plan !== null) {
            return new self($business, $subscription->plan, $subscription);
        }

        return new self($business, Plan::defaultFor($business->type()), null);
    }

    public function has(Feature $feature): bool
    {
        return in_array($feature, $this->features, true);
    }

    /** @return list<Feature> */
    public function features(): array
    {
        return $this->features;
    }

    /** NULL = tak terbatas. */
    public function maxOutlets(): ?int
    {
        return $this->subscription?->max_outlets_override ?? $this->plan?->max_outlets;
    }

    /** NULL = tak terbatas. Owner ikut dihitung sebagai pengguna. */
    public function maxUsers(): ?int
    {
        return $this->subscription?->max_users_override ?? $this->plan?->max_users;
    }

    public function activeOutletCount(): int
    {
        return $this->business->outlets()->where('is_active', true)->count();
    }

    public function activeUserCount(): int
    {
        return $this->business->memberships()->where('is_active', true)->count();
    }

    public function canAddOutlet(): bool
    {
        return $this->maxOutlets() === null || $this->activeOutletCount() < $this->maxOutlets();
    }

    public function canAddUser(): bool
    {
        return $this->maxUsers() === null || $this->activeUserCount() < $this->maxUsers();
    }

    public function planName(): string
    {
        return $this->plan?->name ?? 'Tanpa paket';
    }

    public function inGracePeriod(): bool
    {
        return (bool) $this->subscription?->inGracePeriod();
    }

    public function endsAt(): ?Carbon
    {
        return $this->subscription?->ends_at;
    }

    /** Masa berlaku berakhir dalam $days hari ke depan (atau sudah masuk masa tenggang). */
    public function endsSoon(int $days = 7): bool
    {
        $endsAt = $this->endsAt();

        return $endsAt !== null && $endsAt->lte(now()->addDays($days));
    }

    public function outletLimitMessage(): string
    {
        return "Paket {$this->planName()} maksimal {$this->maxOutlets()} outlet aktif. Upgrade paket untuk menambah outlet.";
    }

    public function userLimitMessage(): string
    {
        return "Paket {$this->planName()} maksimal {$this->maxUsers()} pengguna aktif (termasuk owner). Upgrade paket untuk menambah pengguna.";
    }

    /**
     * Ringkasan untuk API aplikasi kasir.
     *
     * @return array{plan: ?string, plan_name: string, features: list<string>, max_outlets: ?int, max_users: ?int, ends_at: ?string, in_grace_period: bool}
     */
    public function toArray(): array
    {
        return [
            'plan' => $this->plan?->code,
            'plan_name' => $this->planName(),
            'features' => array_map(fn (Feature $f) => $f->value, $this->features),
            'max_outlets' => $this->maxOutlets(),
            'max_users' => $this->maxUsers(),
            'ends_at' => $this->endsAt()?->toIso8601String(),
            'in_grace_period' => $this->inGracePeriod(),
        ];
    }
}
