<?php

namespace App\Http\Controllers\Api\Pabalu;

use App\Enums\BusinessType;
use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/pabalu/plans — daftar paket F&B yang ditawarkan, ditampilkan di halaman harga pabalu.id.
 * Dipanggil server pabalu.id (middleware VerifyPabaluSyncSecret). Sumbernya tabel plans, jadi perubahan
 * harga oleh super admin di sini ikut tampil di pabalu.id. max_* NULL = tak terbatas.
 */
class PlanController extends Controller
{
    /** Tersedia di semua paket (bukan fitur yang dibatasi paket). */
    private const BASE_FEATURES = ['Kasir web & Android, cetak struk'];

    public function __invoke(): JsonResponse
    {
        $plans = Plan::query()->forType(BusinessType::Fnb)->where('is_active', true)->get();

        return response()->json([
            'plans' => $plans->map(fn (Plan $plan) => [
                'code' => $plan->code,
                'name' => $plan->name,
                'tagline' => $plan->tagline,
                'price_monthly' => $plan->custom_pricing ? null : $plan->price_monthly,
                'price_yearly' => $plan->custom_pricing ? null : $plan->price_yearly,
                'custom_pricing' => $plan->custom_pricing,
                'max_outlets' => $plan->max_outlets,
                'max_users' => $plan->max_users,
                'is_featured' => $plan->is_featured,
                'features' => [
                    ...self::BASE_FEATURES,
                    ...array_map(fn (Feature $feature) => $feature->label(), $plan->featureList()),
                ],
            ])->values(),
        ]);
    }
}
