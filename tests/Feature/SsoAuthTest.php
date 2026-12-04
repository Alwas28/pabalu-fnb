<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Controllers\Auth\SsoAuthController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SsoAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.pabalu_sso.url' => 'https://pabalu.test',
            'services.pabalu_sso.client_id' => 'fnb-client',
            'services.pabalu_sso.client_secret' => 'secret',
            'services.pabalu_sso.logout_url' => 'https://pabalu.test/logout',
        ]);
    }

    /** @param  array<string, mixed>  $raw */
    private function fakeSso(string $email, string $id = 'sso-7', array $raw = ['email_verified_at' => '2026-12-01T00:00:00Z']): void
    {
        Socialite::fake('pabalu', SocialiteUser::fake(['id' => $id, 'name' => 'Rina Pemilik', 'email' => $email])->setRaw($raw + ['id' => $id, 'email' => $email]));
    }

    public function test_existing_account_signs_in_with_pabalu_account_and_gets_linked(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Masuk dengan Akun Pabalu');
        $authorize = $this->get(route('auth.sso.redirect'))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://pabalu.test/oauth/authorize?', $authorize);
        $this->assertStringContainsString('client_id=fnb-client', $authorize);
        $this->assertStringContainsString('redirect_uri='.rawurlencode(url('/auth/sso/callback')), $authorize);

        $user =User::factory()->role(UserRole::Owner)->create(['email' => 'pemilik@gmail.com']);

        $this->fakeSso('Pemilik@Gmail.com');
        $this->get(route('auth.sso.callback'))->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('sso-7', $user->fresh()->sso_id);
        $this->assertTrue(session(SsoAuthController::SESSION_FLAG));

        // Keluar dari F&B juga mengakhiri sesi di pabalu.id.
        Volt::test('layout.navigation')->call('logout')->assertRedirect('https://pabalu.test/logout?redirect='.rawurlencode(url('/')));
        $this->assertGuest();
    }

    public function test_new_pabalu_account_is_created_and_sent_to_onboarding(): void
    {
        $this->fakeSso('baru@pabalu.id', 'sso-99');
        $this->get(route('auth.sso.callback'));

        $user = User::where('email', 'baru@pabalu.id')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('sso-99', $user->sso_id);
        $this->assertNotNull($user->email_verified_at);
        $this->get(route('dashboard'))->assertRedirect(route('onboarding'));
    }

    public function test_unverified_conflicting_or_deactivated_accounts_are_rejected(): void
    {
        $this->fakeSso('belum@pabalu.id', raw: ['email_verified_at' => null]);
        $this->get(route('auth.sso.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('sso');
        $this->assertSame(0, User::where('email', 'belum@pabalu.id')->count());

        User::factory()->create(['email' => 'tertaut@pabalu.id', 'sso_id' => 'sso-lain']);
        $this->fakeSso('tertaut@pabalu.id', 'sso-7');
        $this->get(route('auth.sso.callback'))->assertSessionHasErrors('sso');

        User::factory()->create(['email' => 'nonaktif@pabalu.id', 'deactivated_at' => now(), 'deactivation_reason' => 'uji']);
        $this->fakeSso('nonaktif@pabalu.id', 'sso-8');
        $this->get(route('auth.sso.callback'))->assertSessionHasErrors('sso');

        $this->assertGuest();
    }

    public function test_sso_button_is_hidden_until_configured(): void
    {
        config(['services.pabalu_sso.client_id' => null]);

        $this->get(route('login'))->assertOk()->assertDontSee('Masuk dengan Akun Pabalu');
        $this->get(route('auth.sso.redirect'))->assertRedirect(route('login'));
    }

    public function test_pos_app_exchanges_sso_access_token_for_cashier_token(): void
    {
        $kasir = User::factory()->role(UserRole::Kasir)->create(['email' => 'kasir@pabalu.id']);

        Http::fake([
            'pabalu.test/api/user' => Http::response(['id' => 41, 'name' => 'Kasir', 'email' => 'kasir@pabalu.id', 'email_verified_at' => '2026-12-01T00:00:00Z']),
        ]);

        $this->postJson(route('api.v1.auth.sso'), ['access_token' => 'sso-access-token', 'device_name' => 'Tablet 1'])
            ->assertCreated()
            ->assertJsonPath('data.user.email', 'kasir@pabalu.id')
            ->assertJsonStructure(['token']);

        $this->assertSame('41', $kasir->fresh()->sso_id);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer sso-access-token'));
    }

    public function test_pos_app_does_not_create_accounts_and_rejects_invalid_tokens(): void
    {
        Http::fakeSequence('pabalu.test/*')
            ->push(['id' => 50, 'email' => 'asing@pabalu.id', 'email_verified_at' => '2026-12-01T00:00:00Z'])
            ->push(['message' => 'Unauthenticated.'], 401);

        $this->postJson(route('api.v1.auth.sso'), ['access_token' => 'a', 'device_name' => 'Tablet'])->assertUnprocessable()->assertJsonValidationErrors('sso');
        $this->assertSame(0, User::where('email', 'asing@pabalu.id')->count());

        $this->postJson(route('api.v1.auth.sso'), ['access_token' => 'kedaluwarsa', 'device_name' => 'Tablet'])->assertUnprocessable()->assertJsonValidationErrors('access_token');
    }
}
