<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_forbidden_page_shows_reason_account_and_switch_option(): void
    {
        $owner = User::factory()->role(UserRole::Owner)->create(['name' => 'Budi Owner', 'email' => 'budi@pabalu.test']);

        $this->actingAs($owner)->get('/admin')
            ->assertForbidden()
            ->assertSee('Akses ditolak')
            ->assertSee('Halaman ini khusus super admin.')
            ->assertSee('budi@pabalu.test')
            ->assertSee('Keluar &amp; masuk dengan akun lain', false)
            ->assertSee(route('dashboard'), false);

        $this->actingAs($owner)->post(route('logout'))->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_not_found_page(): void
    {
        $this->get('/halaman-yang-tidak-ada')
            ->assertNotFound()
            ->assertSee('Halaman tidak ditemukan')
            ->assertSee(route('login'), false);
    }

    public function test_server_error_never_shows_exception_message(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_tes-error', fn () => throw new \RuntimeException('rahasia internal'));

        $this->get('/_tes-error')->assertStatus(500)->assertSee('Terjadi kesalahan')->assertDontSee('rahasia internal');
    }
}
