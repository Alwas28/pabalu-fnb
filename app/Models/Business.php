<?php

namespace App\Models;

use App\Enums\BusinessType;
use App\Enums\Feature;
use App\Enums\PaymentGateway;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Support\Subscription\Entitlements;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'name', 'phone', 'email', 'address', 'timezone', 'currency',
    'payment_gateway_enabled', 'payment_gateway_provider', 'payment_gateway_sandbox', 'payment_gateway_credentials', 'role_permissions',
])]
#[Hidden(['payment_gateway_credentials'])]
class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use HasFactory;

    /** Cache hak paket per instance (lihat entitlements()). */
    private ?Entitlements $entitlementsCache = null;

    protected function casts(): array
    {
        return [
            'payment_gateway_enabled' => 'boolean',
            'payment_gateway_provider' => PaymentGateway::class,
            'payment_gateway_sandbox' => 'boolean',
            'payment_gateway_credentials' => 'encrypted:array',
            'business_type' => BusinessType::class,
            'role_permissions' => 'array',
            'suspended_at' => 'datetime',
        ];
    }

    /** Ditangguhkan super admin: semua anggotanya tidak bisa memakai bisnis ini. */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function type(): BusinessType
    {
        return $this->business_type ?? BusinessType::Fnb;
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /** Fitur & kuota menurut paket langganan bisnis ini. */
    public function entitlements(): Entitlements
    {
        return $this->entitlementsCache ??= Entitlements::for($this);
    }

    /** Muat ulang hak paket pada permintaan berikutnya (setelah paket diganti). */
    public function forgetEntitlements(): static
    {
        $this->entitlementsCache = null;
        $this->unsetRelation('subscription');

        return $this;
    }

    public function hasFeature(Feature $feature): bool
    {
        return $this->entitlements()->has($feature);
    }

    /** Permission yang membutuhkan fitur berbayar hanya berlaku bila paket bisnis memuat fitur itu. */
    public function allowsPermission(Permission $permission): bool
    {
        $feature = $permission->requiredFeature();

        return $feature === null || $this->hasFeature($feature);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class)->orderBy('name');
    }

    public function menuCategories(): HasMany
    {
        return $this->hasMany(MenuCategory::class)->orderBy('sort_order')->orderBy('name');
    }

    public function menuItems(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }

    public function modifierGroups(): HasMany
    {
        return $this->hasMany(ModifierGroup::class)->orderBy('sort_order')->orderBy('name');
    }

    public function ingredients(): HasMany
    {
        return $this->hasMany(Ingredient::class)->orderBy('name');
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class)->orderBy('name');
    }

    public function quickPurchases(): HasMany
    {
        return $this->hasMany(QuickPurchase::class);
    }

    public function expenseCategories(): HasMany
    {
        return $this->hasMany(ExpenseCategory::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class)->orderBy('name');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(BusinessUser::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'business_users')
            ->using(BusinessUser::class)
            ->withPivot(['id', 'role', 'is_active'])
            ->withTimestamps();
    }

    /**
     * Gateway hanya dianggap aktif bila dinyalakan DAN provider dipilih.
     */
    /**
     * Izin efektif sebuah role di bisnis ini, berurutan: pengaturan owner (bila fitur diaktifkan),
     * pengaturan super admin untuk seluruh aplikasi, lalu izin bawaan role.
     * Owner selalu memegang semua izin; izin khusus owner tidak pernah diberikan ke role lain.
     *
     * @return list<Permission>
     */
    public function permissionsFor(UserRole $role): array
    {
        if ($role === UserRole::Owner) {
            return Permission::cases();
        }

        $custom = (config('features.role_permissions') ? ($this->role_permissions[$role->value] ?? null) : null)
            ?? (PlatformSetting::get(PlatformSetting::ROLE_PERMISSIONS, [])[$role->value] ?? null);
        $permissions = $custom === null
            ? $role->permissions()
            : array_values(array_filter(array_map(fn ($p) => Permission::tryFrom($p), $custom)));

        return array_values(array_filter($permissions, fn (Permission $p) => ! in_array($p, UserRole::ownerOnlyPermissions(), true)));
    }

    public function roleHasPermission(UserRole $role, Permission $permission): bool
    {
        return in_array($permission, $this->permissionsFor($role), true);
    }

    /** Role yang izinnya sudah diubah dari bawaan. */
    public function hasCustomPermissions(UserRole $role): bool
    {
        return isset($this->role_permissions[$role->value]);
    }

    public function paymentGatewayActive(): bool
    {
        return $this->payment_gateway_enabled && $this->payment_gateway_provider !== null;
    }
}
