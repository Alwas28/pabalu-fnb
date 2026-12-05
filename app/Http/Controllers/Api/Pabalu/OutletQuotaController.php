<?php

namespace App\Http\Controllers\Api\Pabalu;

use App\Enums\BusinessType;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use App\Support\Auth\PabaluOutletSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * GET /api/pabalu/outlet-quota — dipanggil server pabalu.id (bukan browser) sebelum owner menambah
 * outlet F&B, agar batas paket diketahui sejak di pabalu.id. Dilindungi kunci bersama PABALU_SSO_SYNC_SECRET.
 *
 * pabalu.id menghitung: active_outlets + outlet F&B miliknya yang belum ada di linked_outlet_ids.
 */
class OutletQuotaController extends Controller
{
    public function __invoke(Request $request, PabaluOutletSync $sync): JsonResponse
    {
        $secret = (string) config('services.pabalu_sso.sync_secret');

        abort_if($secret === '', 404);
        abort_unless(hash_equals($secret, (string) $request->bearerToken()), 401);

        $data = $request->validate([
            'sso_id' => ['required', 'string', 'max:64'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        // Akun yang belum pernah masuk lewat SSO ditautkan berdasarkan email (sama seperti saat login).
        $user = User::where('sso_id', $data['sso_id'])->first()
            ?? (filled($data['email'] ?? null) ? User::where('email', Str::lower($data['email']))->whereNull('sso_id')->first() : null);

        $business = $user ? $sync->ownedBusiness($user) : null;

        // Karyawan bisnis lain / super admin: aplikasi ini tidak akan membuatkan bisnis untuknya.
        if ($user !== null && $business === null && ($user->isSuperAdmin() || $user->memberships()->exists())) {
            return response()->json([
                'can_own_business' => false,
                'message' => $user->isSuperAdmin()
                    ? 'Akun super admin tidak bisa memiliki outlet F&B. Gunakan akun lain untuk usaha Anda.'
                    : 'Akun ini terdaftar sebagai karyawan di Pabalu F&B, sehingga tidak bisa menambah outlet F&B sendiri.',
            ]);
        }

        $entitlements = $business?->entitlements();
        $plan = $entitlements === null ? Plan::defaultFor(BusinessType::Fnb) : null;

        return response()->json([
            'can_own_business' => true,
            'plan_name' => $entitlements?->planName() ?? $plan?->name ?? 'Free',
            'max_outlets' => $entitlements !== null ? $entitlements->maxOutlets() : $plan?->max_outlets,
            'active_outlets' => $entitlements?->activeOutletCount() ?? 0,
            'linked_outlet_ids' => $business ? $business->outlets()->whereNotNull('pabalu_outlet_id')->pluck('pabalu_outlet_id')->values() : [],
            'upgrade_url' => route('subscription'),
        ]);
    }
}
