<?php

namespace App\Support\Subscription;

use App\Enums\Feature;
use App\Enums\KitchenMode;
use App\Enums\UserRole;
use App\Models\Business;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Mengganti paket bisnis dan menegakkan batas paket pada data yang sudah ada.
 *
 * Data tidak pernah dihapus: outlet/pengguna di atas kuota dinonaktifkan (yang terbaru lebih dulu,
 * owner tidak pernah), dan pengaturan outlet untuk fitur yang terkunci dimatikan.
 */
class SubscriptionManager
{
    /**
     * @param  list<Feature>  $extraFeatures
     * @return array{outlets: int, users: int}
     */
    public function assign(
        Business $business,
        Plan $plan,
        ?string $billingCycle = null,
        ?Carbon $endsAt = null,
        array $extraFeatures = [],
        ?int $maxOutletsOverride = null,
        ?int $maxUsersOverride = null,
        ?string $notes = null,
    ): array {
        return DB::transaction(function () use ($business, $plan, $billingCycle, $endsAt, $extraFeatures, $maxOutletsOverride, $maxUsersOverride, $notes) {
            Subscription::updateOrCreate(['business_id' => $business->id], [
                'plan_id' => $plan->id,
                'billing_cycle' => $billingCycle,
                'starts_at' => now(),
                'ends_at' => $endsAt,
                'extra_features' => $extraFeatures === [] ? null : array_map(fn (Feature $f) => $f->value, $extraFeatures),
                'max_outlets_override' => $maxOutletsOverride,
                'max_users_override' => $maxUsersOverride,
                'notes' => $notes,
            ]);

            $business->unsetRelation('subscription')->forgetEntitlements();

            return $this->enforce($business);
        });
    }

    /**
     * Terapkan batas paket saat ini ke data bisnis.
     *
     * @return array{outlets: int, users: int} jumlah outlet & pengguna yang dinonaktifkan
     */
    public function enforce(Business $business): array
    {
        $entitlements = $business->forgetEntitlements()->entitlements();
        $deactivated = ['outlets' => 0, 'users' => 0];

        if (($max = $entitlements->maxOutlets()) !== null) {
            $extra = $business->outlets()->getQuery()->reorder()->where('is_active', true)->orderBy('id')->pluck('id')->slice(max($max, 1));
            $deactivated['outlets'] = $extra->isEmpty() ? 0 : $business->outlets()->getQuery()->whereIn('id', $extra)->update(['is_active' => false]);
        }

        if (($max = $entitlements->maxUsers()) !== null) {
            $extra = $business->memberships()->where('is_active', true)
                ->orderByRaw('case when role = ? then 0 else 1 end', [UserRole::Owner->value])
                ->orderBy('id')->with('user')->get()
                ->slice(max($max, 1))->reject(fn ($membership) => $membership->role === UserRole::Owner);

            foreach ($extra as $membership) {
                $membership->forceFill(['is_active' => false])->save();
                $membership->user?->tokens()->delete();
            }
            $deactivated['users'] = $extra->count();
        }

        $outlets = $business->outlets()->getQuery()->reorder();
        if (! $entitlements->has(Feature::Tables)) {
            (clone $outlets)->update(['tables_enabled' => false, 'table_status_enabled' => false]);
        }
        if (! $entitlements->has(Feature::KitchenDisplay)) {
            (clone $outlets)->where('kitchen_mode', KitchenMode::Display->value)->update(['kitchen_mode' => KitchenMode::Ticket->value]);
        }
        if (! $entitlements->has(Feature::Recipes)) {
            (clone $outlets)->update(['recipe_stock_deduction' => false]);
        }
        if (! $entitlements->has(Feature::OfflinePos)) {
            (clone $outlets)->update(['offline_enabled' => false]);
        }
        if (! $entitlements->has(Feature::PaymentGateway) && $business->payment_gateway_enabled) {
            $business->forceFill(['payment_gateway_enabled' => false])->save();
        }

        return $deactivated;
    }

    /**
     * Turunkan ke paket bawaan semua langganan yang masa berlaku + masa tenggangnya sudah habis.
     *
     * @return int jumlah bisnis yang diturunkan
     */
    public function downgradeExpired(): int
    {
        $count = 0;

        Subscription::query()
            ->with(['business', 'plan'])
            ->whereNotNull('ends_at')
            ->where('ends_at', '<', now()->subDays(Subscription::GRACE_DAYS))
            ->each(function (Subscription $subscription) use (&$count) {
                $business = $subscription->business;
                $default = Plan::defaultFor($business->type());

                if ($default === null) {
                    return;
                }

                $this->assign($business, $default, notes: "Turun otomatis dari paket {$subscription->plan->name}: masa berlaku habis.");
                $count++;
            });

        return $count;
    }
}
