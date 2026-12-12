<?php

namespace App\Support\Auth;

use App\Enums\ServiceType;
use App\Enums\UserRole;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sinkronisasi outlet F&B dari pabalu.id (sumber data outlet) ke aplikasi ini saat masuk lewat SSO.
 *
 * - Pemilik tanpa bisnis → bisnis + outlet dibuat otomatis (onboarding tidak perlu diisi ulang).
 * - Outlet yang sudah tertaut (pabalu_outlet_id) → nama, telepon & alamat diperbarui.
 * - Outlet lama dengan nama sama yang belum tertaut → ditautkan, bukan dibuat ganda.
 * - Outlet baru → dibuat bila kuota paket masih cukup (dengan jam buka, layanan & meja dari form
 *   pabalu.id); bila kuota tidak cukup, dilewati & dilaporkan.
 * - Staf (bukan owner) & super admin tidak pernah membuat bisnis/outlet lewat sinkronisasi.
 */
class PabaluOutletSync
{
    /**
     * @param  array<string, mixed>  $profile  data dari endpoint user SSO (berisi 'outlets')
     * @return array{created: list<string>, skipped: list<string>, limit_message: ?string}
     */
    public function sync(User $user, array $profile): array
    {
        $result = ['created' => [], 'skipped' => [], 'limit_message' => null];
        $remote = $this->fnbOutlets($profile);

        if ($remote->isEmpty() || $user->isSuperAdmin()) {
            return $result;
        }

        return DB::transaction(function () use ($user, $profile, $remote, $result) {
            $business = $this->ownedBusiness($user) ?? $this->createBusiness($user, $profile, $remote->first());

            if ($business === null) {
                return $result;
            }

            foreach ($remote as $data) {
                $attributes = $this->attributes($data);
                $linked = Outlet::where('pabalu_outlet_id', $data['id'])->first();

                if ($linked !== null) {
                    if ($linked->business_id === $business->id) {
                        $linked->fill($attributes)->save();
                    }

                    continue;
                }

                // Outlet yang dibuat sebelum SSO aktif: tautkan bila namanya sama.
                $existing = $business->outlets()
                    ->whereNull('pabalu_outlet_id')
                    ->whereRaw('LOWER(name) = ?', [Str::lower($attributes['name'])])
                    ->first();

                if ($existing !== null) {
                    $existing->forceFill(['pabalu_outlet_id' => $data['id']])->save();

                    continue;
                }

                $business->forgetEntitlements();
                $entitlements = $business->entitlements();

                if (! $entitlements->canAddOutlet()) {
                    $result['skipped'][] = $attributes['name'];
                    $result['limit_message'] = $entitlements->outletLimitMessage();

                    continue;
                }

                $outlet = $business->outlets()->make($attributes + $this->settings($data) + ['code' => $this->nextCode($business)]);
                $outlet->forceFill(['pabalu_outlet_id' => $data['id']])->save();
                $result['created'][] = $outlet->name;

                if ($user->current_outlet_id === null) {
                    $user->forceFill(['current_outlet_id' => $outlet->id])->save();
                }
            }

            $user->forgetMembership();

            return $result;
        });
    }

    /**
     * Aktifkan outlet yang dipilih di pabalu.id bila pengguna berhak mengaksesnya.
     */
    public function activate(User $user, ?string $pabaluOutletId): ?Outlet
    {
        if (blank($pabaluOutletId)) {
            return null;
        }

        $outlet = Outlet::where('pabalu_outlet_id', $pabaluOutletId)->first();

        if ($outlet === null) {
            return null;
        }

        $member = $user->memberships()->where('business_id', $outlet->business_id)->where('is_active', true)->exists();

        if (! $member) {
            return null;
        }

        $user->forceFill(['current_business_id' => $outlet->business_id])->save();
        $user->forgetMembership();

        return $user->switchOutlet($outlet) ? $outlet : null;
    }

    /** @return Collection<int, array<string, mixed>> */
    private function fnbOutlets(array $profile): Collection
    {
        return collect($profile['outlets'] ?? [])
            ->filter(fn ($outlet) => is_array($outlet)
                && ($outlet['app'] ?? null) === 'fnb'
                && filled($outlet['id'] ?? null)
                && filled($outlet['name'] ?? null))
            ->map(fn (array $outlet) => ['id' => (string) $outlet['id']] + $outlet)
            ->values();
    }

    /** @return array{name: string, phone: ?string, address: ?string} */
    private function attributes(array $data): array
    {
        $address = collect([$data['address'] ?? null, $data['city'] ?? null])
            ->map(fn ($part) => trim((string) $part))
            ->filter()
            ->implode(', ');

        return [
            'name' => Str::limit(trim((string) $data['name']), 120, ''),
            'phone' => filled($data['phone'] ?? null) ? Str::limit((string) $data['phone'], 32, '') : null,
            'address' => $address !== '' ? Str::limit($address, 500, '') : null,
        ];
    }

    /**
     * Pengaturan awal dari form pabalu.id (jam buka, jenis layanan, pemakaian meja, status aktif). Hanya dipakai saat
     * outlet dibuat; setelah itu diatur di aplikasi ini dan tidak ditimpa sinkronisasi berikutnya.
     *
     * @return array<string, mixed>
     */
    private function settings(array $data): array
    {
        $settings = [];

        foreach (['opens_at', 'closes_at'] as $key) {
            if (is_string($data[$key] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $data[$key])) {
                $settings[$key] = $data[$key];
            }
        }

        $types = collect($data['service_types'] ?? [])
            ->map(fn ($type) => is_string($type) ? ServiceType::tryFrom($type) : null)
            ->filter()->unique()->values();

        if ($types->isNotEmpty()) {
            $settings['service_types'] = $types->all();
        }

        if (array_key_exists('is_active', $data)) {
            $settings['is_active'] = (bool) $data['is_active'];
        }

        if (array_key_exists('tables_enabled', $data)) {
            $settings['tables_enabled'] = (bool) $data['tables_enabled']
                && ($types->isEmpty() || $types->contains(ServiceType::DineIn));
        }

        return $settings;
    }

    /** Bisnis aktif yang dimiliki pengguna (bisnis yang sedang dipilih didahulukan). */
    public function ownedBusiness(User $user): ?Business
    {
        $memberships = $user->memberships()
            ->where('role', UserRole::Owner)
            ->where('is_active', true)
            ->whereHas('business', fn ($q) => $q->whereNull('suspended_at'))
            ->with('business')
            ->get();

        return ($memberships->firstWhere('business_id', $user->current_business_id) ?? $memberships->first())?->business;
    }

    /** Bisnis baru hanya untuk akun yang belum pernah tergabung di bisnis mana pun (sama seperti onboarding). */
    private function createBusiness(User $user, array $profile, array $firstOutlet): ?Business
    {
        if ($user->memberships()->exists()) {
            return null;
        }

        $business = new Business([
            'name' => Str::limit(trim((string) ($profile['business_name'] ?? '')) ?: (string) $firstOutlet['name'], 120, ''),
            'phone' => filled($profile['phone'] ?? null) ? Str::limit((string) $profile['phone'], 32, '') : null,
        ]);
        $business->owner()->associate($user)->save();

        BusinessUser::create([
            'business_id' => $business->id,
            'user_id' => $user->id,
            'role' => UserRole::Owner,
        ]);

        $user->forceFill(['current_business_id' => $business->id, 'current_outlet_id' => null])->save();
        $user->forgetMembership();

        return $business;
    }

    private function nextCode(Business $business): string
    {
        $used = $business->outlets()->pluck('code')->map(fn ($code) => Str::upper((string) $code))->all();

        for ($i = $business->outlets()->count() + 1; ; $i++) {
            $code = 'OUT'.str_pad((string) $i, 2, '0', STR_PAD_LEFT);

            if (! in_array($code, $used, true)) {
                return $code;
            }
        }
    }
}
