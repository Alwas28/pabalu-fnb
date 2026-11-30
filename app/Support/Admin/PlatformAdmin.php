<?php

namespace App\Support\Admin;

use App\Enums\BusinessType;
use App\Enums\Feature;
use App\Enums\PaymentGateway;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\AdminActivity;
use App\Models\Business;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseCategoryTemplate;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Subscription\SubscriptionManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tindakan super admin terhadap seluruh aplikasi. Setiap tindakan dicatat di admin_activities.
 *
 * - Akun super admin tidak bisa dinonaktifkan dari panel (termasuk dirinya sendiri),
 *   agar pengelola aplikasi tidak terkunci.
 * - Menonaktifkan akun mencabut semua token aplikasi kasir; sesi web berakhir pada permintaan berikutnya.
 */
class PlatformAdmin
{
    /**
     * @throws ValidationException
     */
    public function deactivateUser(User $user, string $reason): void
    {
        $reason = $this->reason($reason);

        if ($user->isSuperAdmin()) {
            throw ValidationException::withMessages(['user' => 'Akun super admin tidak bisa dinonaktifkan dari panel.']);
        }

        if ($user->isDeactivated()) {
            return;
        }

        DB::transaction(function () use ($user, $reason) {
            $user->forceFill(['deactivated_at' => now(), 'deactivation_reason' => $reason])->save();
            $user->tokens()->delete();

            AdminActivity::record('user.deactivated', $user, "{$user->name} ({$user->email})", ['alasan' => $reason]);
        });
    }

    public function activateUser(User $user): void
    {
        if (! $user->isDeactivated()) {
            return;
        }

        $user->forceFill(['deactivated_at' => null, 'deactivation_reason' => null])->save();
        AdminActivity::record('user.activated', $user, "{$user->name} ({$user->email})");
    }

    /**
     * @throws ValidationException
     */
    public function suspendBusiness(Business $business, string $reason): void
    {
        $reason = $this->reason($reason);

        if ($business->isSuspended()) {
            return;
        }

        $business->forceFill(['suspended_at' => now(), 'suspension_reason' => $reason])->save();
        AdminActivity::record('business.suspended', $business, $business->name, ['alasan' => $reason]);
    }

    public function reactivateBusiness(Business $business): void
    {
        if (! $business->isSuspended()) {
            return;
        }

        $business->forceFill(['suspended_at' => null, 'suspension_reason' => null])->save();
        AdminActivity::record('business.reactivated', $business, $business->name);
    }

    /** Kirim link reset password ke email pengguna. */
    public function sendPasswordReset(User $user): string
    {
        $status = Password::sendResetLink(['email' => $user->email]);

        if ($status === Password::RESET_LINK_SENT) {
            AdminActivity::record('user.password_reset', $user, "{$user->name} ({$user->email})");
        }

        return __($status);
    }

    /**
     * Simpan izin bawaan role untuk seluruh aplikasi. Role yang sama dengan bawaan sistem tidak disimpan.
     *
     * @param  array<string, list<string>>  $selected  [role => [nilai Permission, …]]
     */
    public function saveRolePermissions(array $selected): void
    {
        $stored = [];
        $changes = [];
        $current = PlatformSetting::get(PlatformSetting::ROLE_PERMISSIONS, []);

        foreach (self::configurableRoles() as $role) {
            $values = collect($selected[$role->value] ?? [])
                ->filter(fn ($value) => in_array(Permission::tryFrom($value), self::grantablePermissions(), true))
                ->unique()->sort()->values()->all();
            $default = self::defaultPermissions($role);
            $before = collect($current[$role->value] ?? $default)->sort()->values()->all();

            if ($values !== $default) {
                $stored[$role->value] = $values;
            }

            $added = array_values(array_diff($values, $before));
            $removed = array_values(array_diff($before, $values));

            if ($added || $removed) {
                $label = fn (array $list) => collect($list)->map(fn ($v) => Permission::from($v)->label())->join(', ') ?: '—';
                $changes[$role->label()] = ['ditambah' => $label($added), 'dicabut' => $label($removed)];
            }
        }

        PlatformSetting::put(PlatformSetting::ROLE_PERMISSIONS, $stored ?: null);

        if ($changes) {
            AdminActivity::record('roles.updated', null, 'Izin bawaan role', $changes);
        }
    }

    /**
     * Tambah kategori pengeluaran bawaan. Bisnis mendapatkannya saat membuka menu Pengeluaran.
     *
     * @throws ValidationException
     */
    public function createExpenseCategory(string $name): ExpenseCategoryTemplate
    {
        $template = ExpenseCategoryTemplate::create(['name' => $this->expenseCategoryName($name)]);
        AdminActivity::record('expense_category.created', $template, $template->name);

        return $template;
    }

    /**
     * Ganti nama kategori bawaan beserta salinannya di setiap bisnis. Bila bisnis sudah punya kategori
     * sendiri dengan nama baru, pengeluarannya digabung ke kategori tersebut.
     *
     * @throws ValidationException
     */
    public function renameExpenseCategory(ExpenseCategoryTemplate $template, string $name): void
    {
        $name = $this->expenseCategoryName($name, $template);
        $before = $template->name;

        if ($name === $before) {
            return;
        }

        DB::transaction(function () use ($template, $name, $before) {
            $template->update(['name' => $name]);

            foreach ($template->categories()->get() as $category) {
                $sameName = ExpenseCategory::where('business_id', $category->business_id)
                    ->where('name', $name)->whereKeyNot($category->id)->first();

                if ($sameName === null) {
                    $category->update(['name' => $name]);

                    continue;
                }

                Expense::where('expense_category_id', $category->id)->update(['expense_category_id' => $sameName->id]);
                $sameName->update(['template_id' => $template->id]);
                $category->delete();
            }

            AdminActivity::record('expense_category.renamed', $template, $name, ['sebelumnya' => $before]);
        });
    }

    /** Kategori bawaan nonaktif tidak ditawarkan lagi saat mencatat; riwayat pengeluarannya tetap utuh. */
    public function setExpenseCategoryActive(ExpenseCategoryTemplate $template, bool $active): void
    {
        if ($template->is_active === $active) {
            return;
        }

        $template->update(['is_active' => $active]);
        AdminActivity::record($active ? 'expense_category.activated' : 'expense_category.deactivated', $template, $template->name);
    }

    /* ─────────────── Paket langganan ─────────────── */

    /**
     * Tambah / ubah paket. Perubahan fitur & kuota langsung ditegakkan pada bisnis pemakai paket ini.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function savePlan(?Plan $plan, array $input): Plan
    {
        $type = BusinessType::tryFrom((string) ($input['business_type'] ?? '')) ?? $plan?->business_type ?? BusinessType::Fnb;
        $featureValues = array_map(fn (Feature $f) => $f->value, $type->features());

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:60'],
            'code' => ['required', 'alpha_dash', 'max:40', Rule::unique('plans', 'code')->where('business_type', $type->value)->ignore($plan?->id)],
            'tagline' => ['nullable', 'string', 'max:160'],
            'price_monthly' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'price_yearly' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'custom_pricing' => ['boolean'],
            'max_outlets' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_users' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'features' => ['array'],
            'features.*' => [Rule::in($featureValues)],
            'is_default' => ['boolean'],
            'is_featured' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ], [], [
            'name' => 'nama paket', 'code' => 'kode', 'price_monthly' => 'harga bulanan', 'price_yearly' => 'harga tahunan',
            'max_outlets' => 'maksimal outlet', 'max_users' => 'maksimal pengguna', 'sort_order' => 'urutan',
        ])->validate();

        $data['code'] = strtolower($data['code']);
        $data['business_type'] = $type;
        $data['features'] = array_values(array_intersect($featureValues, $data['features'] ?? []));
        $data['is_default'] = (bool) ($data['is_default'] ?? false);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        if ($plan?->is_default && ! $data['is_default']) {
            throw ValidationException::withMessages(['is_default' => 'Harus ada satu paket bawaan. Jadikan paket lain sebagai bawaan terlebih dahulu.']);
        }
        if ($data['is_default'] && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => 'Paket bawaan harus aktif.']);
        }

        return DB::transaction(function () use ($plan, $data) {
            $before = $plan?->only(['name', 'price_monthly', 'price_yearly', 'max_outlets', 'max_users', 'features', 'is_active']);

            if ($data['is_default']) {
                Plan::query()->where('business_type', $data['business_type'])->where('id', '!=', $plan?->id ?? 0)->update(['is_default' => false]);
            }

            $plan = $plan ? tap($plan)->update($data) : Plan::create($data);

            if ($before === null) {
                AdminActivity::record('plan.created', $plan, $plan->name);

                return $plan;
            }

            $after = $plan->only(array_keys($before));
            $changes = collect($after)->filter(fn ($value, $key) => $value !== $before[$key])
                ->map(fn ($value, $key) => [$this->planValue($key, $before[$key]), $this->planValue($key, $value)])->all();

            if ($changes !== []) {
                AdminActivity::record('plan.updated', $plan, $plan->name, $changes);
            }

            $this->enforcePlan($plan);

            return $plan;
        });
    }

    /**
     * @throws ValidationException
     */
    public function deletePlan(Plan $plan): void
    {
        if ($plan->is_default) {
            throw ValidationException::withMessages(['plan' => 'Paket bawaan tidak bisa dihapus.']);
        }
        if ($plan->subscriptions()->exists()) {
            throw ValidationException::withMessages(['plan' => 'Paket masih dipakai bisnis. Nonaktifkan saja agar tidak ditawarkan lagi.']);
        }

        AdminActivity::record('plan.deleted', null, $plan->name);
        $plan->delete();
    }

    /**
     * Ganti paket sebuah bisnis (aktivasi manual setelah pembayaran diverifikasi).
     *
     * @param  array<string, mixed>  $input
     * @return array{outlets: int, users: int} outlet & pengguna yang dinonaktifkan karena melebihi kuota
     *
     * @throws ValidationException
     */
    public function assignPlan(Business $business, array $input): array
    {
        $featureValues = array_map(fn (Feature $f) => $f->value, $business->type()->features());

        $data = Validator::make($input, [
            'plan_id' => ['required', Rule::exists('plans', 'id')->where('business_type', $business->type()->value)],
            'billing_cycle' => ['nullable', Rule::in(array_keys(Subscription::CYCLES))],
            'ends_at' => ['nullable', 'date', 'after:today'],
            'extra_features' => ['array'],
            'extra_features.*' => [Rule::in($featureValues)],
            'max_outlets_override' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_users_override' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], [
            'plan_id' => 'paket', 'ends_at' => 'berlaku sampai', 'max_outlets_override' => 'kuota outlet khusus', 'max_users_override' => 'kuota pengguna khusus',
        ])->validate();

        $plan = Plan::findOrFail($data['plan_id']);
        $before = $business->entitlements()->planName();
        $endsAt = filled($data['ends_at'] ?? null) ? Carbon::parse($data['ends_at'], $business->timezone)->endOfDay() : null;

        $result = app(SubscriptionManager::class)->assign(
            $business,
            $plan,
            billingCycle: $data['billing_cycle'] ?? null,
            endsAt: $endsAt,
            extraFeatures: Feature::fromValues($data['extra_features'] ?? []),
            maxOutletsOverride: $data['max_outlets_override'] ?? null,
            maxUsersOverride: $data['max_users_override'] ?? null,
            notes: $data['notes'] ?? null,
        );

        AdminActivity::record('subscription.changed', $business, $business->name, array_filter([
            'paket' => [$before, $plan->name],
            'berlaku sampai' => $endsAt?->translatedFormat('d M Y') ?? 'Tanpa batas',
            'outlet dinonaktifkan' => $result['outlets'] ?: null,
            'pengguna dinonaktifkan' => $result['users'] ?: null,
        ]));

        return $result;
    }

    /**
     * Atur payment gateway sebuah bisnis. Hanya bisa diaktifkan bila paket langganan bisnis
     * (atau fitur tambahannya) memuat Payment gateway. Kredensial disimpan terenkripsi;
     * key yang dikosongkan berarti tidak diubah.
     *
     * @param  array{enabled?: bool, provider?: ?string, sandbox?: bool, server_key?: ?string, client_key?: ?string}  $input
     *
     * @throws ValidationException
     */
    public function saveGateway(Business $business, array $input): void
    {
        $enabled = (bool) ($input['enabled'] ?? false);
        $hasCredentials = ! empty($business->payment_gateway_credentials['server_key'] ?? null);

        if ($enabled && ! $business->forgetEntitlements()->hasFeature(Feature::PaymentGateway)) {
            throw ValidationException::withMessages(['enabled' => "Paket {$business->entitlements()->planName()} tidak memuat Payment gateway. Ganti paket atau tambahkan sebagai fitur tambahan terlebih dahulu."]);
        }

        $data = Validator::make($input, [
            'enabled' => ['boolean'],
            'provider' => [Rule::requiredIf($enabled), 'nullable', Rule::enum(PaymentGateway::class)],
            'sandbox' => ['boolean'],
            'server_key' => [Rule::requiredIf($enabled && ! $hasCredentials), 'nullable', 'string', 'max:255'],
            'client_key' => ['nullable', 'string', 'max:255'],
        ], [
            'provider.required' => 'Pilih provider payment gateway.',
            'server_key.required' => 'Server key wajib diisi saat gateway diaktifkan.',
        ])->validate();

        $credentials = $business->payment_gateway_credentials ?? [];
        foreach (['server_key', 'client_key'] as $key) {
            if (filled($data[$key] ?? null)) {
                $credentials[$key] = $data[$key];
            }
        }

        $business->forceFill([
            'payment_gateway_enabled' => $enabled,
            'payment_gateway_provider' => $data['provider'] ?? null,
            'payment_gateway_sandbox' => (bool) ($data['sandbox'] ?? true),
            'payment_gateway_credentials' => $credentials ?: null,
        ])->save();

        AdminActivity::record('gateway.updated', $business, $business->name, [
            'status' => $enabled ? 'Aktif' : 'Nonaktif',
            'provider' => $business->payment_gateway_provider?->label() ?? '—',
            'mode' => $business->payment_gateway_sandbox ? 'Sandbox' : 'Produksi',
        ]);
    }

    /** Tegakkan batas paket pada semua bisnis pemakainya (termasuk bisnis tanpa langganan bila paket bawaan). */
    private function enforcePlan(Plan $plan): void
    {
        $manager = app(SubscriptionManager::class);

        Business::query()
            ->where('business_type', $plan->business_type)
            ->where(fn ($query) => $query
                ->whereHas('subscription', fn ($q) => $q->where('plan_id', $plan->id))
                ->when($plan->is_default, fn ($q) => $q->orWhereDoesntHave('subscription')))
            ->each(fn (Business $business) => $manager->enforce($business));
    }

    private function planValue(string $key, mixed $value): string
    {
        return match (true) {
            $key === 'features' => collect(Feature::fromValues($value))->map->label()->join(', ') ?: '—',
            $key === 'is_active' => $value ? 'Aktif' : 'Nonaktif',
            in_array($key, ['max_outlets', 'max_users'], true) => $value === null ? 'Tak terbatas' : (string) $value,
            in_array($key, ['price_monthly', 'price_yearly'], true) => $value === null ? '—' : 'Rp '.number_format((int) $value, 0, ',', '.'),
            default => (string) $value,
        };
    }

    /** @return list<UserRole> */
    public static function configurableRoles(): array
    {
        return array_values(array_filter(UserRole::cases(), fn (UserRole $role) => $role->isConfigurable()));
    }

    /**
     * Izin yang boleh diberikan ke role selain owner.
     *
     * @return list<Permission>
     */
    public static function grantablePermissions(): array
    {
        return array_values(array_filter(Permission::cases(), fn (Permission $p) => ! in_array($p, UserRole::ownerOnlyPermissions(), true)));
    }

    /** @return list<string> */
    public static function defaultPermissions(UserRole $role): array
    {
        return collect($role->permissions())
            ->filter(fn (Permission $p) => in_array($p, self::grantablePermissions(), true))
            ->map(fn (Permission $p) => $p->value)
            ->sort()->values()->all();
    }

    /**
     * @throws ValidationException
     */
    private function expenseCategoryName(string $name, ?ExpenseCategoryTemplate $ignore = null): string
    {
        return Validator::make(['name' => trim($name)], [
            'name' => ['required', 'string', 'max:80', Rule::unique('expense_category_templates', 'name')->ignore($ignore)],
        ], [], ['name' => 'nama kategori'])->validate()['name'];
    }

    /**
     * @throws ValidationException
     */
    private function reason(string $reason): string
    {
        return Validator::make(['reason' => trim($reason)], ['reason' => ['required', 'string', 'max:255']], [], ['reason' => 'alasan'])
            ->validate()['reason'];
    }
}
