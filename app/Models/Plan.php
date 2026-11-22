<?php

namespace App\Models;

use App\Enums\BusinessType;
use App\Enums\Feature;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Paket langganan untuk satu jenis bisnis. max_outlets / max_users NULL = tak terbatas.
 */
#[Fillable([
    'business_type', 'code', 'name', 'tagline', 'price_monthly', 'price_yearly', 'custom_pricing',
    'max_outlets', 'max_users', 'features', 'is_default', 'is_featured', 'is_active', 'sort_order',
])]
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'business_type' => BusinessType::class,
            'price_monthly' => 'integer',
            'price_yearly' => 'integer',
            'custom_pricing' => 'boolean',
            'max_outlets' => 'integer',
            'max_users' => 'integer',
            'features' => 'array',
            'is_default' => 'boolean',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * @return list<Feature>
     */
    public function featureList(): array
    {
        return Feature::fromValues($this->features);
    }

    public function includes(Feature $feature): bool
    {
        return in_array($feature->value, $this->features ?? [], true);
    }

    public function isFree(): bool
    {
        return ! $this->custom_pricing && $this->price_monthly === 0;
    }

    /** Paket bawaan (Free) sebuah jenis bisnis — dipakai bisnis tanpa langganan atau yang masa berlakunya habis. */
    public static function defaultFor(BusinessType $type): ?self
    {
        return self::query()->where('business_type', $type)->where('is_default', true)->first();
    }

    /** @param  Builder<self>  $query */
    public function scopeForType(Builder $query, BusinessType $type): void
    {
        $query->where('business_type', $type)->orderBy('sort_order')->orderBy('id');
    }
}
