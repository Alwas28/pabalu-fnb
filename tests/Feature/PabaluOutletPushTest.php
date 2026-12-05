<?php

namespace Tests\Feature;

use App\Enums\ServiceType;
use App\Enums\UserRole;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Outlet F&B dibuat di pabalu.id lalu dikirim ke aplikasi ini (POST /api/pabalu/outlets).
 */
class PabaluOutletPushTest extends TestCase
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

    private function push(array $outlet = [], array $user = [], string $secret = 'kunci-bersama')
    {
        return $this->withToken($secret)->postJson('/api/pabalu/outlets', [
            'user' => $user + [
                'id' => '42', 'name' => 'Budi', 'email' => 'budi@pabalu.id', 'email_verified' => true,
                'is_super_admin' => false, 'phone' => '081234567890', 'business_name' => 'Warung Budi',
            ],
            'outlet' => $outlet + [
                'id' => '501', 'name' => 'Warung Budi Pusat', 'phone' => '081234567890', 'city' => 'Kendari',
                'address' => 'Jl. Mawar 1', 'opens_at' => '08:00', 'closes_at' => '21:30',
                'service_types' => ['dine_in', 'takeaway'], 'tables_enabled' => true,
            ],
        ]);
    }

    public function test_requires_the_shared_secret(): void
    {
        $this->push(secret: 'salah')->assertUnauthorized();

        config(['services.pabalu_sso.sync_secret' => null]);
        $this->push()->assertNotFound();
        $this->assertSame(0, Outlet::count());
    }

    public function test_new_account_gets_business_and_outlet_with_settings_from_pabalu(): void
    {
        $this->push()->assertCreated()->assertJsonPath('status', 'created');

        $user = User::firstWhere('sso_id', '42');
        $this->assertSame('budi@pabalu.id', $user->email);
        $business = $user->activeBusiness();
        $this->assertSame('Warung Budi', $business->name);

        $outlet = Outlet::firstWhere('pabalu_outlet_id', '501');
        $this->assertSame($business->id, $outlet->business_id);
        $this->assertSame('Jl. Mawar 1, Kendari', $outlet->address);
        $this->assertSame('08:00', substr((string) $outlet->opens_at, 0, 5));
        $this->assertSame('21:30', substr((string) $outlet->closes_at, 0, 5));
        $this->assertEquals([ServiceType::DineIn, ServiceType::Takeaway], $outlet->service_types->all());
        $this->assertTrue($outlet->tables_enabled);

        // Dikirim ulang: tidak dibuat ganda.
        $this->push()->assertOk()->assertJsonPath('status', 'linked');
        $this->assertSame(1, Outlet::where('pabalu_outlet_id', '501')->count());
    }

    public function test_tables_need_dine_in(): void
    {
        $this->push(['service_types' => ['takeaway'], 'tables_enabled' => true])->assertCreated();

        $this->assertFalse(Outlet::firstWhere('pabalu_outlet_id', '501')->tables_enabled);
    }

    public function test_existing_owner_gets_outlet_in_their_business(): void
    {
        $owner = User::factory()->role(UserRole::Owner)->create(['sso_id' => '42']);
        $business = $owner->activeBusiness();
        $business->forgetEntitlements();
        config(['services.pabalu_sso.sync_secret' => 'kunci-bersama']);

        $response = $this->push(user: ['email' => $owner->email]);

        if ($business->entitlements()->maxOutlets() !== null && $business->outlets()->count() >= $business->entitlements()->maxOutlets()) {
            $response->assertUnprocessable()->assertJsonStructure(['message']);
            $this->assertNull(Outlet::firstWhere('pabalu_outlet_id', '501'));

            return;
        }

        $response->assertCreated();
        $this->assertSame($business->id, Outlet::firstWhere('pabalu_outlet_id', '501')->business_id);
    }

    public function test_staff_super_admin_and_unverified_accounts_are_rejected(): void
    {
        User::factory()->role(UserRole::Kasir)->create(['sso_id' => '42', 'email' => 'budi@pabalu.id']);
        $this->push()->assertUnprocessable()->assertJsonPath('message', 'Akun ini terdaftar sebagai karyawan di Pabalu F&B, sehingga tidak bisa menambah outlet F&B sendiri.');

        $this->push(user: ['id' => '43', 'email' => 'admin@pabalu.id', 'is_super_admin' => true])->assertUnprocessable();
        $this->push(user: ['id' => '44', 'email' => 'baru@pabalu.id', 'email_verified' => false])->assertUnprocessable();

        $this->assertSame(0, Outlet::whereNotNull('pabalu_outlet_id')->count());
    }
}
