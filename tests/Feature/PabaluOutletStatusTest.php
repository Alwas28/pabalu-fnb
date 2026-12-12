<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Outlet;
use App\Models\Plan;
use App\Models\User;
use App\Support\Subscription\SubscriptionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Status aktif/nonaktif outlet diubah dari dashboard pabalu.id (PATCH /api/pabalu/outlets/{id}/status).
 */
class PabaluOutletStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.pabalu_sso.sync_secret' => 'kunci-bersama']);
    }

    private function linkedOutlet(): array
    {
        $owner = User::factory()->role(UserRole::Owner)->create(['sso_id' => '7']);
        $outlet = $owner->activeBusiness()->outlets()->first();
        $outlet->forceFill(['pabalu_outlet_id' => '501'])->save();

        return [$owner, $outlet];
    }

    private function setStatus(string $id, bool $active, string $ssoId = '7', string $secret = 'kunci-bersama')
    {
        return $this->withToken($secret)->patchJson("/api/pabalu/outlets/{$id}/status", [
            'user' => ['id' => $ssoId, 'email' => 'owner@pabalu.test'],
            'is_active' => $active,
        ]);
    }

    public function test_owner_deactivates_and_reactivates_outlet(): void
    {
        [, $outlet] = $this->linkedOutlet();

        $this->setStatus('501', false, secret: 'salah')->assertUnauthorized();

        $this->setStatus('501', false)->assertOk()->assertJsonPath('is_active', false);
        $this->assertFalse($outlet->fresh()->is_active);

        $this->setStatus('501', true)->assertOk()->assertJsonPath('is_active', true);
        $this->assertTrue($outlet->fresh()->is_active);
    }

    public function test_unknown_outlet_and_non_owner(): void
    {
        $this->linkedOutlet();

        $this->setStatus('999', false)->assertNotFound();

        User::factory()->role(UserRole::Kasir)->create(['sso_id' => '8']);
        $this->setStatus('501', false, '8')->assertUnprocessable();
        $this->assertTrue(Outlet::firstWhere('pabalu_outlet_id', '501')->is_active);
    }

    public function test_reactivation_respects_plan_limit(): void
    {
        [$owner, $outlet] = $this->linkedOutlet();
        $business = $owner->activeBusiness();
        app(SubscriptionManager::class)->assign($business, Plan::where('code', 'starter')->sole(), maxOutletsOverride: 1);

        // Outlet ini dinonaktifkan, lalu kuota 1 outlet terpakai oleh outlet aktif lain.
        $outlet->forceFill(['is_active' => false])->save();
        $business->outlets()->create(['code' => 'OUT99', 'name' => 'Outlet Lain']);
        $business->refresh()->forgetEntitlements();

        $this->setStatus('501', true)->assertUnprocessable()->assertJsonStructure(['message']);
        $this->assertFalse($outlet->fresh()->is_active);
    }
}
