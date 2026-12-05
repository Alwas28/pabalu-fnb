<?php

namespace Tests\Feature;

use App\Enums\BusinessType;
use App\Enums\UserRole;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Outlet F&B dibuat di pabalu.id; pabalu.id menanyakan kuota paket ke aplikasi ini sebelum menyimpan.
 */
class PabaluOutletQuotaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.pabalu_sso.url' => 'https://pabalu.test',
            'services.pabalu_sso.client_id' => 'fnb-client',
            'services.pabalu_sso.client_secret' => 'secret',
            'services.pabalu_sso.sync_secret' => 'kunci-bersama',
        ]);
    }

    private function quota(array $query, string $secret = 'kunci-bersama')
    {
        return $this->withToken($secret)->getJson('/api/pabalu/outlet-quota?'.http_build_query($query));
    }

    public function test_endpoint_requires_the_shared_secret(): void
    {
        $this->quota(['sso_id' => '1'], 'salah')->assertUnauthorized();
        $this->getJson('/api/pabalu/outlet-quota?sso_id=1')->assertUnauthorized();

        config(['services.pabalu_sso.sync_secret' => null]);
        $this->quota(['sso_id' => '1'])->assertNotFound();
    }

    public function test_new_pabalu_account_gets_default_plan_quota(): void
    {
        $default = Plan::defaultFor(BusinessType::Fnb);

        $this->quota(['sso_id' => '99', 'email' => 'baru@pabalu.id'])
            ->assertOk()
            ->assertJsonPath('can_own_business', true)
            ->assertJsonPath('max_outlets', $default?->max_outlets)
            ->assertJsonPath('active_outlets', 0)
            ->assertJsonPath('linked_outlet_ids', []);
    }

    public function test_owner_quota_counts_active_outlets_and_lists_linked_ones(): void
    {
        $owner = User::factory()->role(UserRole::Owner)->create(['sso_id' => '7']);
        $business = $owner->activeBusiness();
        $business->outlets()->first()->forceFill(['pabalu_outlet_id' => '501'])->save();

        $this->quota(['sso_id' => '7'])
            ->assertOk()
            ->assertJsonPath('can_own_business', true)
            ->assertJsonPath('plan_name', $business->entitlements()->planName())
            ->assertJsonPath('max_outlets', $business->entitlements()->maxOutlets())
            ->assertJsonPath('active_outlets', 1)
            ->assertJsonPath('linked_outlet_ids', ['501'])
            ->assertJsonPath('upgrade_url', route('subscription'));

        // Belum pernah masuk lewat SSO: dicocokkan lewat email.
        $other = User::factory()->role(UserRole::Owner)->create(['email' => 'lama@pabalu.id']);
        $this->quota(['sso_id' => '8', 'email' => 'Lama@Pabalu.id'])->assertJsonPath('active_outlets', 1);
        $this->assertNull($other->fresh()->sso_id);
    }

    public function test_staff_cannot_own_fnb_outlets(): void
    {
        User::factory()->role(UserRole::Kasir)->create(['sso_id' => '9']);

        $this->quota(['sso_id' => '9'])
            ->assertOk()
            ->assertJsonPath('can_own_business', false)
            ->assertJsonStructure(['message']);
    }

    public function test_linked_owner_adds_outlets_through_pabalu(): void
    {
        $owner = User::factory()->role(UserRole::Owner)->create(['sso_id' => '7']);
        $this->actingAs($owner);

        $this->get(route('settings.business'))->assertSee('https://pabalu.test/dashboard/outlet/tambah?app=fnb', false);
        Volt::test('pages.settings.outlet-form')->assertRedirect('https://pabalu.test/dashboard/outlet/tambah?app=fnb');
    }

    public function test_local_account_still_adds_outlets_here(): void
    {
        $owner = User::factory()->role(UserRole::Owner)->create();
        $this->actingAs($owner);

        $this->get(route('settings.business'))->assertDontSee('pabalu.test/dashboard/outlet/tambah', false);
        Volt::test('pages.settings.outlet-form')->assertNoRedirect();
    }
}
