<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Daftar paket F&B untuk halaman harga pabalu.id. */
class PabaluPlansTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.pabalu_sso.sync_secret' => 'kunci-bersama']);
    }

    public function test_endpoint_requires_the_shared_secret(): void
    {
        $this->getJson('/api/pabalu/plans')->assertUnauthorized();
        $this->withToken('salah')->getJson('/api/pabalu/plans')->assertUnauthorized();
    }

    public function test_lists_active_plans_in_order_with_current_prices(): void
    {
        Plan::where('code', 'starter')->update(['price_monthly' => 59000]);
        Plan::where('code', 'professional')->update(['is_active' => false]);

        $response = $this->withToken('kunci-bersama')->getJson('/api/pabalu/plans')->assertOk()
            ->assertJsonPath('plans.0.max_outlets', 1)
            ->assertJsonPath('plans.1.price_monthly', 59000)
            ->assertJsonPath('plans.1.price_yearly', 490000)
            ->assertJsonPath('plans.2.is_featured', true);

        $this->assertSame(['free', 'starter', 'business', 'enterprise'], $response->json('plans.*.code'));
        $this->assertContains(Feature::Inventory->label(), $response->json('plans.1.features'));
        // Harga khusus & kuota tak terbatas dikirim sebagai null.
        $this->assertTrue($response->json('plans.3.custom_pricing'));
        $this->assertNull($response->json('plans.3.price_monthly'));
        $this->assertNull($response->json('plans.3.max_outlets'));
    }
}
