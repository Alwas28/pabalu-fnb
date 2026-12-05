<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Controllers\Auth\SsoAuthController;
use App\Http\Middleware\FollowPabaluSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Satu akun Pabalu per browser: sesi di sini mengikuti penanda sesi pabalu.id.
 */
class FollowPabaluSessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.pabalu_sso.url' => 'https://pabalu.test',
            'services.pabalu_sso.client_id' => 'fnb-client',
            'services.pabalu_sso.client_secret' => 'secret',
            'services.pabalu_sso.session_check' => true,
        ]);
    }

    private function owner(string $ssoId = '7'): User
    {
        return User::factory()->role(UserRole::Owner)->create(['sso_id' => $ssoId]);
    }

    public function test_same_account_keeps_session(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->withSession([SsoAuthController::SESSION_FLAG => true])
            ->withUnencryptedCookie(FollowPabaluSession::COOKIE, '7')
            ->get(route('dashboard'))->assertOk();
        $this->assertAuthenticatedAs($owner);
    }

    public function test_different_account_at_pabalu_switches_via_sso(): void
    {
        $admin = User::factory()->create(['sso_id' => '1', 'is_super_admin' => true]);

        $this->actingAs($admin)->withSession([SsoAuthController::SESSION_FLAG => true])
            ->withUnencryptedCookie(FollowPabaluSession::COOKIE, '7')
            ->get('/admin')
            ->assertRedirect(route('auth.sso.redirect', ['next' => '/admin']));
        $this->assertGuest();
    }

    public function test_password_login_is_ended_when_another_pabalu_account_is_active(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);

        // Tanpa akun di pabalu.id: akses darurat lewat password tetap jalan.
        $this->actingAs($admin)->get('/admin')->assertOk();

        $this->actingAs($admin)->withUnencryptedCookie(FollowPabaluSession::COOKIE, '7')->get('/admin')
            ->assertRedirect(route('auth.sso.redirect', ['next' => '/admin']));
        $this->assertGuest();
    }

    public function test_logout_at_pabalu_ends_sso_session(): void
    {
        $this->actingAs($this->owner())->withSession([SsoAuthController::SESSION_FLAG => true])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', FollowPabaluSession::MESSAGE);
        $this->assertGuest();
    }

    public function test_sso_routes_and_disabled_check_are_not_affected(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->withSession([SsoAuthController::SESSION_FLAG => true])
            ->get(route('auth.sso.redirect', ['outlet' => '5']))->assertRedirect();
        $this->assertAuthenticatedAs($owner);

        config(['services.pabalu_sso.session_check' => false]);
        $this->actingAs($owner)->withSession([SsoAuthController::SESSION_FLAG => true])->get(route('dashboard'))->assertOk();
    }
}
