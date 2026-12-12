<?php

namespace App\Http\Controllers\Api\Pabalu;

use App\Enums\ServiceType;
use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Support\Auth\PabaluOutletSync;
use App\Support\Auth\SsoAccounts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /api/pabalu/outlets — dipanggil server pabalu.id tepat setelah owner membuat outlet F&B di sana.
 * Akun & bisnis disiapkan bila belum ada, lalu outlet dibuat (atau ditautkan) di aplikasi ini.
 *
 * 201/200 = outlet tersedia; 422 = ditolak (kuota paket penuh, akun karyawan/super admin, email belum
 * terverifikasi) dan pabalu.id membatalkan outlet tsb.
 */
class OutletPushController extends Controller
{
    public function __invoke(Request $request, SsoAccounts $accounts, PabaluOutletSync $sync): JsonResponse
    {
        $data = $request->validate([
            'user' => ['required', 'array'],
            'user.id' => ['required', 'string', 'max:64'],
            'user.email' => ['required', 'email', 'max:255'],
            'outlet' => ['required', 'array'],
            'outlet.id' => ['required', 'string', 'max:64'],
            'outlet.name' => ['required', 'string', 'max:120'],
            'outlet.opens_at' => ['nullable', 'date_format:H:i'],
            'outlet.closes_at' => ['nullable', 'date_format:H:i'],
            'outlet.service_types' => ['nullable', 'array'],
            'outlet.service_types.*' => [Rule::enum(ServiceType::class)],
            'outlet.tables_enabled' => ['nullable', 'boolean'],
            'outlet.is_active' => ['nullable', 'boolean'],
        ]);

        $profile = $request->input('user');
        $user = $accounts->resolve($profile);

        $result = $sync->sync($user, [
            'business_name' => $profile['business_name'] ?? null,
            'phone' => $profile['phone'] ?? null,
            'outlets' => [['app' => 'fnb'] + $request->input('outlet')],
        ]);

        $outlet = Outlet::where('pabalu_outlet_id', $data['outlet']['id'])->first();

        if ($outlet === null || ! $user->memberships()->where('business_id', $outlet->business_id)->exists()) {
            return response()->json([
                'message' => $result['limit_message'] ?? match (true) {
                    $user->isSuperAdmin() => 'Akun super admin tidak bisa memiliki outlet F&B. Gunakan akun lain untuk usaha Anda.',
                    default => 'Akun ini terdaftar sebagai karyawan di Pabalu F&B, sehingga tidak bisa menambah outlet F&B sendiri.',
                },
            ], 422);
        }

        $created = in_array($outlet->name, $result['created'], true);

        return response()->json([
            'status' => $created ? 'created' : 'linked',
            'fnb_outlet_id' => $outlet->id,
            'code' => $outlet->code,
        ], $created ? 201 : 200);
    }
}
