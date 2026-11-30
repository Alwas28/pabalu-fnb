<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\KitchenMode;
use App\Enums\PaymentGateway;
use App\Enums\Permission;
use App\Models\AdminActivity;
use App\Models\Business;
use App\Models\Outlet;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Navigation;
use App\Support\Subscription\SubscriptionManager;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Data demo: 1 bisnis (paket Enterprise dari seeder), 3 outlet aktif (KDI, BAU, KLK), 7 anggota aktif.
 * Paket bawaan migrasi: Free (1 outlet/1 pengguna), Starter (1/2), Business (2/5), Professional (5/15), Enterprise.
 */
class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->business = Business::where('name', 'Pabalu Coffee & Kitchen')->sole();
        $this->owner = User::where('email', 'pabalu.owner@gmail.com')->sole();
    }

    private function plan(string $code): Plan
    {
        return Plan::where('code', $code)->sole();
    }

    private function switchPlan(string $code, ?Carbon $endsAt = null): void
    {
        app(SubscriptionManager::class)->assign($this->business, $this->plan($code), endsAt: $endsAt);
        $this->business->refresh()->forgetEntitlements();
    }

    public function test_locked_features_deny_permission_routes_and_show_locked_menu_to_owner(): void
    {
        $this->switchPlan('starter');
        $owner = $this->owner->fresh();

        $this->assertTrue($owner->hasPermission(Permission::ManageInventory));
        $this->assertFalse($owner->hasPermission(Permission::ViewFinance));
        $this->assertTrue($owner->roleAllows(Permission::ViewFinance));

        $this->actingAs($owner);
        $this->get(route('inventory.index'))->assertOk();
        $this->get(route('finance.index'))->assertForbidden();
        $this->get(route('kitchen.index'))->assertForbidden();
        // Fitur tanpa permission khusus dijaga middleware 'feature:' → owner diarahkan ke halaman Langganan.
        $this->get(route('settings.audit'))->assertRedirect(route('subscription'));
        $this->get(route('inventory.export', ['from' => now()->toDateString(), 'to' => now()->toDateString()]))->assertRedirect(route('subscription'));

        $finance = collect(Navigation::for($owner)['Bisnis'])->firstWhere('route', 'finance.index');
        $this->assertTrue($finance['locked']);

        // Selain owner tidak melihat menu terkunci sama sekali dan tidak bisa membuka halaman Langganan.
        $admin = User::where('email', 'pabalu.admin@gmail.com')->sole();
        $this->assertTrue($admin->roleAllows(Permission::ManageTables));
        $this->assertNotContains('tables.index', collect(Navigation::for($admin))->flatten(1)->pluck('route'));

        $this->get(route('subscription'))->assertOk()->assertSee('Starter')->assertSee('Professional');
        $this->actingAs($admin)->get(route('subscription'))->assertForbidden();
    }

    public function test_downgrade_deactivates_extra_outlets_and_members_and_turns_off_locked_outlet_settings(): void
    {
        Outlet::where('business_id', $this->business->id)->update([
            'tables_enabled' => true, 'kitchen_mode' => KitchenMode::Display, 'recipe_stock_deduction' => true, 'offline_enabled' => true,
        ]);

        $this->switchPlan('starter');

        $outlets = $this->business->outlets()->reorder('id')->get();
        $this->assertSame([true, false, false], $outlets->pluck('is_active')->all());
        $this->assertTrue($outlets->every(fn (Outlet $o) => ! $o->tables_enabled && $o->kitchen_mode === KitchenMode::Ticket && ! $o->recipe_stock_deduction));
        // Starter tetap boleh kasir offline.
        $this->assertTrue($outlets->first()->offline_enabled);

        $active = $this->business->memberships()->where('is_active', true)->with('user')->get();
        $this->assertCount(2, $active);
        $this->assertContains('pabalu.owner@gmail.com', $active->pluck('user.email'));

        // Data tidak dihapus: upgrade lagi tidak menyalakan ulang otomatis, owner memilih sendiri.
        $this->assertSame(3, $this->business->outlets()->count());
        $this->assertSame(7, $this->business->memberships()->count());
    }

    public function test_outlet_and_user_quota_block_adding_and_reactivating(): void
    {
        $this->switchPlan('business');
        $this->actingAs($this->owner->fresh());

        // 2 outlet aktif = kuota penuh.
        $this->get(route('settings.outlets.create'))->assertRedirect(route('settings.business'));
        $inactive = $this->business->outlets()->where('is_active', false)->sole();
        Volt::test('pages.settings.outlet-form', ['outlet' => $inactive])
            ->set('isActive', true)
            ->call('save')
            ->assertHasErrors('isActive');
        $this->assertFalse($inactive->fresh()->is_active);

        // 5 pengguna aktif = kuota penuh.
        Volt::test('pages.employees.index')
            ->set('name', 'Kasir Baru')->set('email', 'kasir.baru@example.com')->set('password', 'Password123!')
            ->set('role', 'kasir')->set('outletIds', [(string) $this->business->outlets()->where('is_active', true)->value('id')])
            ->set('isActive', true)
            ->call('save')
            ->assertHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'kasir.baru@example.com']);

        $this->switchPlan('professional');
        $this->actingAs($this->owner->fresh());
        Volt::test('pages.settings.outlet-form', ['outlet' => $inactive])->set('isActive', true)->call('save')->assertHasNoErrors();
        $this->assertTrue($inactive->fresh()->is_active);
    }

    public function test_locked_outlet_settings_are_saved_off_even_if_submitted(): void
    {
        $this->switchPlan('starter');
        $outlet = $this->business->outlets()->where('is_active', true)->sole();

        $this->actingAs($this->owner->fresh());
        Volt::test('pages.settings.outlet-form', ['outlet' => $outlet])
            ->set('serviceTypes', ['dine_in', 'takeaway'])
            ->set('tablesEnabled', true)
            ->set('kitchenMode', 'display')
            ->set('recipeStockDeduction', true)
            ->call('save')
            ->assertHasNoErrors();

        $outlet->refresh();
        $this->assertFalse($outlet->tables_enabled);
        $this->assertSame(KitchenMode::Ticket, $outlet->kitchen_mode);
        $this->assertFalse($outlet->recipe_stock_deduction);
    }

    public function test_grace_period_keeps_features_then_expiry_downgrades_to_free(): void
    {
        $this->switchPlan('business', now()->subDays(3));
        $this->assertTrue($this->business->entitlements()->inGracePeriod());
        $this->assertTrue($this->business->hasFeature(Feature::Finance));

        $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()->assertSee('Masa tenggang');

        $this->travel(5)->days();
        $this->business->forgetEntitlements();
        // Lewat masa tenggang: langsung diperlakukan Free walau perintah terjadwal belum berjalan.
        $this->assertFalse($this->business->hasFeature(Feature::Finance));
        $this->assertSame('Free', $this->business->entitlements()->planName());

        $this->artisan('pabalu:subscriptions-expire')->assertSuccessful();

        $subscription = $this->business->subscription()->sole();
        $this->assertTrue($subscription->plan->is_default);
        $this->assertNull($subscription->ends_at);
        $this->assertSame(1, $this->business->outlets()->where('is_active', true)->count());
        $this->assertSame(1, $this->business->memberships()->where('is_active', true)->count());
    }

    public function test_menu_variants_are_kept_when_editing_menu_without_the_feature(): void
    {
        $this->switchPlan('free');
        $item = $this->business->menuItems()->whereHas('variants')->firstOrFail();
        $variantCount = $item->variants()->count();

        $this->actingAs($this->owner->fresh());
        $this->get(route('menu.modifiers'))->assertRedirect(route('subscription'));
        Volt::test('pages.menu.items.form', ['menuItem' => $item])
            ->set('variants', [])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame($variantCount, $item->variants()->count());
    }

    public function test_pos_api_reports_plan_and_only_permissions_the_plan_allows(): void
    {
        $this->switchPlan('starter');
        Sanctum::actingAs($this->owner->fresh(), ['pos']);

        $this->getJson(route('api.v1.me'))
            ->assertOk()
            ->assertJsonPath('data.subscription.plan', 'starter')
            ->assertJsonPath('data.subscription.max_outlets', 1);

        $permissions = $this->getJson(route('api.v1.me'))->json('data.permissions');
        $this->assertNotContains('finance.view', $permissions);
        $this->assertContains('inventory.manage', $permissions);
    }

    public function test_super_admin_creates_updates_and_deletes_plans(): void
    {
        $admin = User::where('email', UserSeeder::SUPER_ADMIN['email'])->sole();
        $this->actingAs($admin)->get(route('admin.plans'))->assertOk()->assertSee('Matriks Fitur');
        $this->actingAs($this->owner)->get(route('admin.plans'))->assertForbidden();

        $this->actingAs($admin);
        Volt::test('pages.admin.plans')
            ->dispatch('plan-create')
            ->set('name', 'Warung Plus')->set('code', 'warung-plus')->set('priceMonthly', '29000')
            ->set('maxOutlets', '1')->set('maxUsers', '3')->set('features', ['inventory', 'reports'])
            ->call('save')
            ->assertHasNoErrors();

        $plan = Plan::where('code', 'warung-plus')->sole();
        $this->assertSame(['inventory', 'reports'], $plan->features);
        $this->assertSame(3, $plan->max_users);

        // Kode unik per jenis bisnis.
        Volt::test('pages.admin.plans')->dispatch('plan-create')->set('name', 'Dobel')->set('code', 'starter')->call('save')->assertHasErrors('code');

        // Mengubah paket yang dipakai bisnis langsung menegakkan kuotanya.
        $this->switchPlan('business');
        Volt::test('pages.admin.plans')->call('edit', $this->plan('business')->id)->set('maxOutlets', '1')->call('save')->assertHasNoErrors();
        $this->assertSame(1, $this->business->outlets()->where('is_active', true)->count());
        $this->assertTrue(AdminActivity::where('action', 'plan.updated')->exists());

        // Paket yang masih dipakai atau paket bawaan tidak bisa dihapus; paket bawaan tidak bisa dilepas begitu saja.
        Volt::test('pages.admin.plans')->call('delete', $this->plan('business')->id);
        $this->assertModelExists($this->plan('business'));
        Volt::test('pages.admin.plans')->call('edit', $this->plan('free')->id)->set('isDefault', false)->call('save')->assertHasErrors('is_default');

        Volt::test('pages.admin.plans')->call('delete', $plan->id);
        $this->assertModelMissing($plan);
    }

    public function test_super_admin_assigns_plan_with_period_and_custom_quota(): void
    {
        $admin = User::where('email', UserSeeder::SUPER_ADMIN['email'])->sole();
        $this->actingAs($admin);

        Volt::test('pages.admin.businesses.show', ['business' => $this->business])
            ->call('openPlan')
            ->set('planId', (string) $this->plan('business')->id)
            ->set('billingCycle', 'monthly')
            ->set('maxOutletsOverride', '3')
            ->set('extraFeatures', ['audit_log'])
            ->call('savePlan')
            ->assertHasNoErrors();

        $subscription = Subscription::where('business_id', $this->business->id)->sole();
        $this->assertSame($this->plan('business')->id, $subscription->plan_id);
        $this->assertTrue($subscription->ends_at->isFuture());

        $entitlements = $this->business->fresh()->entitlements();
        $this->assertSame(3, $entitlements->maxOutlets());
        $this->assertTrue($entitlements->has(Feature::AuditLog));
        $this->assertFalse($entitlements->has(Feature::StockTransfer));
        $this->assertSame(3, $this->business->outlets()->where('is_active', true)->count());
        $this->assertSame(5, $this->business->memberships()->where('is_active', true)->count());

        Volt::test('pages.admin.businesses.show', ['business' => $this->business])
            ->call('openPlan')->set('endsAt', now()->subDay()->toDateString())->call('savePlan')->assertHasErrors('ends_at');
    }

    public function test_super_admin_enables_payment_gateway_only_when_plan_includes_it(): void
    {
        $admin = User::where('email', UserSeeder::SUPER_ADMIN['email'])->sole();
        $this->switchPlan('business');
        $this->actingAs($admin);

        $gateway = fn () => Volt::test('pages.admin.businesses.show', ['business' => $this->business->fresh()])
            ->call('openGateway')
            ->set('gatewayEnabled', true)
            ->set('gatewayProvider', PaymentGateway::Midtrans->value)
            ->set('gatewayServerKey', 'SB-Mid-server-secret');

        $gateway()->call('saveGateway')->assertHasErrors('enabled');
        $this->assertFalse($this->business->fresh()->paymentGatewayActive());

        $this->switchPlan('professional');
        $this->actingAs($admin);
        Volt::test('pages.admin.businesses.show', ['business' => $this->business->fresh()])
            ->call('openGateway')->set('gatewayEnabled', true)->set('gatewayProvider', '')->call('saveGateway')
            ->assertHasErrors(['provider', 'server_key']);
        $gateway()->call('saveGateway')->assertHasNoErrors();

        $business = $this->business->fresh();
        $this->assertTrue($business->paymentGatewayActive());
        $this->assertSame('SB-Mid-server-secret', $business->payment_gateway_credentials['server_key']);
        $this->assertStringNotContainsString('SB-Mid-server-secret', (string) $business->getRawOriginal('payment_gateway_credentials'));
        $this->assertTrue(AdminActivity::where('action', 'gateway.updated')->exists());

        // Turun ke paket tanpa Payment gateway → gateway dimatikan otomatis, kredensial tetap tersimpan.
        $this->switchPlan('business');
        $this->assertFalse($this->business->fresh()->paymentGatewayActive());
        $this->assertNotEmpty($this->business->fresh()->payment_gateway_credentials);
    }

    public function test_owner_requests_plan_and_super_admin_activation_clears_the_request(): void
    {
        $this->switchPlan('starter');
        $this->actingAs($this->owner->fresh());

        Volt::test('pages.settings.subscription')
            ->set('billingCycle', 'monthly')
            ->call('requestPlan', $this->plan('professional')->id)
            ->assertHasNoErrors()
            ->assertSee('Menunggu aktivasi paket Professional');

        $subscription = $this->business->subscription()->sole();
        $this->assertSame($this->plan('professional')->id, $subscription->requested_plan_id);
        // Permintaan belum mengubah hak paket.
        $this->assertSame('Starter', $this->business->fresh()->entitlements()->planName());

        // Paket bawaan tidak perlu diminta.
        Volt::test('pages.settings.subscription')->call('requestPlan', $this->plan('free')->id)->assertHasErrors('plan');

        $admin = User::where('email', UserSeeder::SUPER_ADMIN['email'])->sole();
        $this->actingAs($admin)->get(route('admin.businesses.index', ['status' => 'requests']))->assertOk()->assertSee('Minta Professional');

        Volt::test('pages.admin.businesses.show', ['business' => $this->business->fresh()])
            ->call('openPlan')
            ->assertSet('planId', (string) $this->plan('professional')->id)
            ->assertSet('billingCycle', 'monthly')
            ->call('savePlan')
            ->assertHasNoErrors();

        $subscription->refresh();
        $this->assertSame($this->plan('professional')->id, $subscription->plan_id);
        $this->assertNull($subscription->requested_plan_id);
        $this->assertTrue($subscription->ends_at->isFuture());
    }

    public function test_owner_can_cancel_a_plan_request(): void
    {
        $this->switchPlan('free');
        $this->actingAs($this->owner->fresh());

        Volt::test('pages.settings.subscription')
            ->call('requestPlan', $this->plan('business')->id)
            ->call('cancelRequest');

        $this->assertNull($this->business->subscription()->sole()->requested_plan_id);
    }
}
