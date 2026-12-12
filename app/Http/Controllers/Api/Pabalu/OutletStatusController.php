<?php

namespace App\Http\Controllers\Api\Pabalu;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PATCH /api/pabalu/outlets/{pabaluOutletId}/status — dipanggil server pabalu.id saat owner
 * mengaktifkan / menonaktifkan outlet di dashboard pabalu.id.
 *
 * 404 = outlet belum ada di aplikasi ini (pabalu.id cukup menyimpan statusnya);
 * 422 = ditolak (bukan owner, atau kuota paket penuh saat mengaktifkan kembali).
 */
class OutletStatusController extends Controller
{
    public function __invoke(Request $request, string $pabaluOutletId): JsonResponse
    {
        $data = $request->validate([
            'user.id' => ['required', 'string', 'max:64'],
            'is_active' => ['required', 'boolean'],
        ]);

        $outlet = Outlet::where('pabalu_outlet_id', $pabaluOutletId)->first();

        if ($outlet === null) {
            return response()->json(['message' => 'Outlet belum ada di Pabalu F&B.'], 404);
        }

        $user = User::where('sso_id', $data['user']['id'])->first();
        $isOwner = $user !== null && $user->memberships()
            ->where('business_id', $outlet->business_id)
            ->where('role', UserRole::Owner)
            ->where('is_active', true)
            ->exists();

        if (! $isOwner) {
            return response()->json(['message' => 'Hanya owner bisnis yang bisa mengubah status outlet ini.'], 422);
        }

        $active = (bool) $data['is_active'];
        $business = $outlet->business;

        if ($active && ! $outlet->is_active) {
            $business->forgetEntitlements();
            $entitlements = $business->entitlements();

            if (! $entitlements->canAddOutlet()) {
                return response()->json(['message' => $entitlements->outletLimitMessage()], 422);
            }
        }

        $outlet->forceFill(['is_active' => $active])->save();
        $business->forgetEntitlements();

        return response()->json(['is_active' => $outlet->is_active]);
    }
}
