<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Controllers\Auth\SsoAuthController;
use App\Models\Outlet;
use App\Models\User;
use App\Notifications\StaffInvitation;
use App\Support\Auth\SsoAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Akun Pabalu sebagai satu-satunya sumber akun: profil mengikuti pabalu.id dan karyawan
 * pun wajib masuk lewat SSO (PABALU_SSO_ENFORCE). Password lokal hanya untuk super admin.
 */
class SsoEnforcementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.pabalu_sso.url' => 'https://pabalu.test',
            'services.pabalu_sso.client_id' => 'fnb-client',
            'services.pabalu_sso.client_secret' => 'secret',
            'services.pabalu_sso.enforce' => true,
        ]);
    }

    private function fakeSso(string $id, string $email, string $name, array $extra = []): void
    {
        Socialite::fake('pabalu', SocialiteUser::fake(['id' => $id, 'name' => $name, 'email' => $email])
            ->setRaw(['id' => $id, 'name' => $name, 'email' => $email, 'email_verified_at' => '2026-12-01T00:00:00Z'] + $extra));
    }

    public function test_super_admin_status_follows_pabalu_admin_panel(): void
    {
        $this->fakeSso('sso-admin', 'admin@pabalu.id', 'Admin Pabalu', ['is_super_admin' => true]);
        $this->get(route('auth.sso.callback'))->assertRedirect(route('admin.dashboard', absolute: false));

        $admin = User::where('email', 'admin@pabalu.id')->sole();
        $this->assertTrue($admin->isSuperAdmin());

        // Dicabut di pabalu.id → ikut dicabut saat masuk berikutnya.
        auth()->logout();
        $this->fakeSso('sso-admin', 'admin@pabalu.id', 'Admin Pabalu', ['is_super_admin' => false]);
        $this->get(route('auth.sso.callback'));
        $this->assertFalse($admin->fresh()->isSuperAdmin());
    }

    public function test_super_admin_from_pabalu_lands_on_requested_admin_page(): void
    {
        $this->get(route('auth.sso.redirect', ['next' => '/admin/roles']));
        $this->fakeSso('sso-admin', 'admin@pabalu.id', 'Admin Pabalu', ['is_super_admin' => true]);

        $this->get(route('auth.sso.callback'))->assertRedirect('/admin/roles');
        $this->get('/admin/roles')->assertOk();
    }

    public function test_next_must_be_a_local_path_and_admin_pages_need_super_admin(): void
    {
        $this->get(route('auth.sso.redirect', ['next' => '//evil.test/x']));
        $this->assertNull(session(SsoAuthController::NEXT_SESSION));
        $this->get(route('auth.sso.redirect', ['next' => 'https://evil.test']));
        $this->assertNull(session(SsoAuthController::NEXT_SESSION));

        $owner = User::factory()->role(UserRole::Owner)->create(['sso_id' => 'sso-8']);
        $this->get(route('auth.sso.redirect', ['next' => '/admin/roles']));
        $this->fakeSso('sso-8', $owner->email, $owner->name, ['is_super_admin' => true]);

        $this->get(route('auth.sso.callback'))->assertRedirect(route('dashboard'));
        $this->assertFalse($owner->fresh()->isSuperAdmin());
    }

    public function test_business_member_is_never_promoted_to_super_admin(): void
    {
        $owner = User::factory()->role(UserRole::Owner)->create(['sso_id' => 'sso-7']);

        $this->fakeSso('sso-7', $owner->email, $owner->name, ['is_super_admin' => true]);
        $this->get(route('auth.sso.callback'))->assertRedirect();

        $this->assertFalse($owner->fresh()->isSuperAdmin());
    }

    public function test_name_and_email_follow_pabalu_account(): void
    {
        $user = User::factory()->role(UserRole::Owner)->create(['name' => 'Nama Lama', 'email' => 'lama@pabalu.id', 'sso_id' => 'sso-5']);

        $this->fakeSso('sso-5', 'Baru@Pabalu.id', 'Nama Baru');
        $this->get(route('auth.sso.callback'))->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(['Nama Baru', 'baru@pabalu.id'], [$user->fresh()->name, $user->fresh()->email]);
    }

    public function test_email_is_not_taken_from_another_local_account(): void
    {
        User::factory()->create(['email' => 'dipakai@pabalu.id']);
        $user = User::factory()->role(UserRole::Owner)->create(['email' => 'saya@pabalu.id', 'sso_id' => 'sso-6']);

        $this->fakeSso('sso-6', 'dipakai@pabalu.id', 'Nama Baru');
        $this->get(route('auth.sso.callback'))->assertRedirect();

        $this->assertSame(['Nama Baru', 'saya@pabalu.id'], [$user->fresh()->name, $user->fresh()->email]);
    }

    public function test_staff_cannot_use_password_login_when_enforced(): void
    {
        $staff = User::factory()->role(UserRole::Kasir)->create();

        Volt::test('pages.auth.login')
            ->set('form.email', $staff->email)
            ->set('form.password', 'password')
            ->call('login')
            ->assertHasErrors(['form.email' => SsoAccounts::PASSWORD_LOGIN_MESSAGE]);

        $this->assertGuest();

        $this->postJson('/api/v1/auth/login', ['email' => $staff->email, 'password' => 'password', 'device_name' => 'POS 1'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', SsoAccounts::PASSWORD_LOGIN_MESSAGE);
    }

    public function test_super_admin_keeps_password_login(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();

        Volt::test('pages.auth.login')
            ->set('form.email', $admin->email)
            ->set('form.password', 'password')
            ->call('login')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($admin);
    }

    public function test_password_login_still_works_when_enforcement_is_off(): void
    {
        config(['services.pabalu_sso.enforce' => false]);
        $staff = User::factory()->role(UserRole::Kasir)->create();

        Volt::test('pages.auth.login')
            ->set('form.email', $staff->email)
            ->set('form.password', 'password')
            ->call('login')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($staff);
    }

    public function test_login_page_puts_password_form_behind_admin_toggle(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Owner &amp; karyawan masuk dengan Akun Pabalu', false)
            ->assertSee('Masuk dengan password (khusus admin aplikasi)')
            ->assertSee('https://pabalu.test/lupa-kata-sandi');
    }

    public function test_owner_invites_staff_without_password_and_staff_signs_in_with_pabalu(): void
    {
        Notification::fake();
        $owner = User::factory()->role(UserRole::Owner)->create(['name' => 'Bu Rina']);
        $outlet = $owner->activeBusiness()->outlets()->first();

        $this->actingAs($owner);
        Volt::test('pages.employees.index')
            ->call('create')
            ->assertDontSee('Password awal')
            ->set('name', 'Wati Kasir')
            ->set('email', 'Wati.Kasir@gmail.com')
            ->set('role', UserRole::Kasir->value)
            ->set('outletIds', [(string) $outlet->id])
            ->call('save')
            ->assertHasNoErrors();

        $wati = User::where('email', 'wati.kasir@gmail.com')->sole();
        Notification::assertSentTo($wati, StaffInvitation::class, function (StaffInvitation $invite, array $channels, User $notifiable) {
            $mail = $invite->toMail($notifiable);

            return $invite->roleLabel === UserRole::Kasir->label()
                && $mail->actionUrl === 'https://pabalu.test/register?email=wati.kasir%40gmail.com';
        });

        // Karyawan mendaftar di pabalu.id dengan email yang sama, lalu masuk lewat SSO → akun tertaut.
        auth()->logout();
        $this->fakeSso('sso-wati', 'wati.kasir@gmail.com', 'Wati');
        $this->get(route('auth.sso.callback'))->assertRedirect();

        $this->assertAuthenticatedAs($wati);
        $this->assertSame('sso-wati', $wati->fresh()->sso_id);
        $this->assertSame(UserRole::Kasir, $wati->fresh()->currentRole());
        $this->assertSame(Outlet::count(), Outlet::count());
    }
}
