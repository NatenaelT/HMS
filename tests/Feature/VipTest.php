<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Vip\Exceptions\VipException;
use App\Domain\Vip\Models\VipGuest;
use App\Domain\Vip\Services\VipService;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * VIP Guest module (registry `vip_guest`): tier validation, notes, entitlement
 * gate and cross-tenant isolation.
 */
class VipTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): VipService
    {
        return app(VipService::class);
    }

    public function test_profile_tier_and_notes(): void
    {
        $tenant = $this->makeTenant('vip_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $guest = $svc->createProfile(['name' => 'Amb. Tesfaye', 'tier' => 'gold', 'preferences' => 'High floor, no nuts']);
            $this->assertSame('gold', $guest->tier);

            $svc->setTier($guest, 'platinum');
            $this->assertSame('platinum', $guest->fresh()->tier);

            $svc->addNote($guest, 'Prefers early check-in', 'Front desk');
            $this->assertSame(1, $guest->fresh()->notes()->count());

            $this->expectException(VipException::class);
            $svc->setTier($guest, 'titanium'); // invalid tier
        });
    }

    public function test_profiles_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('vip_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->createProfile(['name' => 'Secret VIP', 'tier' => 'diamond'])->id;
        });

        $tenantB = $this->makeTenant('vip_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(VipGuest::query()->find($id));
            $this->assertSame(0, VipGuest::query()->count());
        });

        $this->assertNotNull(VipGuest::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/vip')->assertOk()->assertSee('VIP');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'vip_guest'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'vip_guest');
    }
}
