<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Langganan aktif sebuah bisnis (satu baris per bisnis).
 *
 * ends_at NULL = tanpa batas waktu (paket Free atau kontrak khusus). Setelah ends_at lewat ada
 * masa tenggang GRACE_DAYS hari; sesudahnya bisnis diperlakukan sebagai paket bawaan (Free).
 * extra_features & max_*_override dipakai super admin untuk penyesuaian per bisnis (mis. Enterprise).
 */
#[Fillable([
    'business_id', 'plan_id', 'billing_cycle', 'starts_at', 'ends_at',
    'extra_features', 'max_outlets_override', 'max_users_override', 'notes',
    'requested_plan_id', 'requested_billing_cycle', 'requested_at',
])]
class Subscription extends Model
{
    public const GRACE_DAYS = 7;

    public const CYCLES = ['monthly' => 'Bulanan', 'yearly' => 'Tahunan'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'extra_features' => 'array',
            'max_outlets_override' => 'integer',
            'max_users_override' => 'integer',
            'requested_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** Paket yang diminta owner dan menunggu aktivasi super admin. */
    public function requestedPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'requested_plan_id');
    }

    /** Masa berlaku sudah lewat tetapi masih dalam masa tenggang. */
    public function inGracePeriod(): bool
    {
        return $this->ends_at !== null && $this->ends_at->isPast() && ! $this->isExpired();
    }

    /** Masa berlaku + masa tenggang sudah habis. */
    public function isExpired(): bool
    {
        return $this->ends_at !== null && $this->graceEndsAt()->isPast();
    }

    public function graceEndsAt(): ?Carbon
    {
        return $this->ends_at?->copy()->addDays(self::GRACE_DAYS);
    }
}
