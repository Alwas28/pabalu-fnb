<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Controllers\Auth\SsoAuthController;
use App\Models\Business;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Outlet F&B dibuat di pabalu.id lalu disinkronkan ke aplikasi ini saat masuk lewat SSO.
 */
class PabaluOutletSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.pabalu_sso.url' => 'https://pabalu.test',
            'services.pabalu_sso.client_id' => 'fnb-client',
            'services.pabalu_sso.client_secret' => 'secret',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $outlets
     */
    private function fakeSso(string $email, array $outlets, string $id = 'sso-1', array $extra = []): void
    {
        $raw = $extra + [
            'id' => $id,
            'email' => $email,
            'name' => 'Rina Pemilik',
            'email_verified_at' => '2026-12-01T00:00:00Z',
            'business_name' => 'Kopi Senja',
            'phone' => '081234567890',
            'outlets' => $outlets,
        ];

        Socialite::fake('pabalu', SocialiteUser::fake(['id' => $id, 'name' => 'Rina Pemilik', 'email' => $email])->setRaw($raw));
    }

    /** Jalankan SSO lengkap: redirect (opsional ?outlet=) lalu callback. */
    private function signInFromPabalu(?string $outlet = null)
    {
        $this->get(route('auth.sso.redirect', $outlet ? ['outlet' => $outlet] : []))->assertRedirect();

        return $this->get(route('auth.sso.callback'));
    }

    public function test_new_owner_gets_business_and_outlet_without_onboarding(): void
    {
        $this->fakeSso('rina@pabalu.id', [
            ['id' => '11', 'name' => 'Kopi Senja Pusat', 'type' => 'kafe-coffee-shop', 'app' => 'fnb', 'city' => 'Kendari', 'address' => 'Jl. Mawar 1', 'phone' => '0811111111'],
            ['id' => '12', 'name' => 'Laundry Bersih', 'type' => 'laundry', 'app' => null],
        ]);

        $this->signInFromPabalu('11')->assertRedirect(route('dashboard'));

        $user = User::where('email', 'rina@pabalu.id')->sole();
        $business = Business::where('owner_id', $user->id)->sole();
        $outlet = $business->outlets()->sole();

        $this->assertSame('Kopi Senja', $business->name);
        $this->assertSame(['11', 'Kopi Senja Pusat', 'OUT01', 'Jl. Mawar 1, Kendari', '0811111111'], [
            $outlet->pabalu_outlet_id, $outlet->name, $outlet->code, $outlet->address, $outlet->phone,
        ]);
        $this->assertSame(UserRole::Owner, $user->fresh()->currentRole());
        $this->assertSame($outlet->id, $user->fresh()->currentOutlet()->id);
        $this->assertSame('Outlet aktif: Kopi Senja Pusat.', session('toast'));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_selected_outlet_from_pabalu_becomes_active(): void
    {
        $user = User::factory()->role(UserRole::Owner)->create(['email' => 'rina@pabalu.id', 'sso_id' => 'sso-1']);
        $business = $user->activeBusiness();
        $first = $business->outlets()->first();
        $first->forceFill(['pabalu_outlet_id' => '21'])->save();
        $second = Outlet::factory()->for($business)->create(['code' => 'OUT02']);
        $second->forceFill(['pabalu_outlet_id' => '22'])->save();

        $outlets = [
            ['id' => '21', 'name' => 'Cabang Satu', 'app' => 'fnb'],
            ['id' => '22', 'name' => 'Cabang Dua', 'app' => 'fnb'],
        ];

        $this->fakeSso('rina@pabalu.id', $outlets);
        $this->signInFromPabalu('22')->assertRedirect(route('dashboard'));
        $this->assertSame($second->id, $user->fresh()->current_outlet_id);

        // Sudah masuk pun tetap bisa berpindah outlet dari pabalu.id (rute SSO tanpa middleware guest).
        $this->fakeSso('rina@pabalu.id', $outlets);
        $this->signInFromPabalu('21')->assertRedirect(route('dashboard'));
        $this->assertSame($first->id, $user->fresh()->current_outlet_id);

        // Nama outlet mengikuti pabalu.id (sumber data).
        $this->assertSame('Cabang Dua', $second->fresh()->name);
    }

    public function test_existing_outlet_with_same_name_is_linked_not_duplicated(): void
    {
        $user = User::factory()->role(UserRole::Owner)->create(['email' => 'rina@pabalu.id']);
        $outlet = $user->activeBusiness()->outlets()->first();

        $this->fakeSso('rina@pabalu.id', [['id' => '31', 'name' => strtoupper($outlet->name), 'app' => 'fnb']]);
        $this->signInFromPabalu('31')->assertRedirect(route('dashboard'));

        $this->assertSame(1, $user->activeBusiness()->outlets()->count());
        $this->assertSame('31', $outlet->fresh()->pabalu_outlet_id);
    }

    public function test_outlets_over_plan_limit_are_skipped_with_message(): void
    {
        $this->fakeSso('rina@pabalu.id', [
            ['id' => '41', 'name' => 'Warung A', 'app' => 'fnb'],
            ['id' => '42', 'name' => 'Warung B', 'app' => 'fnb'],
        ]);

        $this->signInFromPabalu('42')->assertRedirect(route('dashboard'));

        $business = Business::sole();
        $this->assertSame(['Warung A'], $business->outlets()->pluck('name')->all());
        $this->assertStringStartsWith('Outlet Warung B belum ditambahkan.', session('toast'));
    }

    public function test_staff_never_creates_business_from_pabalu_outlets(): void
    {
        $user = User::factory()->role(UserRole::Kasir)->create(['email' => 'kasir@pabalu.id']);
        $before = Outlet::count();

        $this->fakeSso('kasir@pabalu.id', [['id' => '51', 'name' => 'Warung Kasir', 'app' => 'fnb']]);
        $this->signInFromPabalu('51');

        $this->assertSame($before, Outlet::count());
        $this->assertSame(1, Business::count());
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_outlet_parameter_is_ignored(): void
    {
        $this->get(route('auth.sso.redirect', ['outlet' => '<script>']))->assertRedirect();
        $this->assertNull(session(SsoAuthController::OUTLET_SESSION));

        $this->get(route('auth.sso.redirect', ['outlet' => '77']))->assertRedirect();
        $this->assertSame('77', session(SsoAuthController::OUTLET_SESSION));
    }

    public function test_registration_happens_on_pabalu_when_sso_is_enabled(): void
    {
        $this->get(route('register'))->assertRedirect('https://pabalu.test/register');
        $this->get(route('register.verify'))->assertRedirect('https://pabalu.test/register');
        $this->get(route('register.google'))->assertRedirect('https://pabalu.test/register');

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Masuk dengan Akun Pabalu')
            ->assertSee('https://pabalu.test/register')
            ->assertDontSee('Masuk dengan Google');
    }

    public function test_registration_stays_local_when_sso_is_disabled(): void
    {
        config(['services.pabalu_sso.client_id' => null]);

        $this->get(route('register'))->assertOk();
        $this->get(route('login'))->assertOk()->assertDontSee('Masuk dengan Akun Pabalu');
    }

    public function test_sso_user_without_fnb_outlet_is_sent_to_pabalu_to_create_one(): void
    {
        $this->fakeSso('baru@pabalu.id', []);
        $this->signInFromPabalu();

        $this->get(route('dashboard'))->assertRedirect(route('onboarding'));
        Volt::test('pages.onboarding')->assertRedirect('https://pabalu.test/dashboard/outlet/tambah?app=fnb');
    }
}
