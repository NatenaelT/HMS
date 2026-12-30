<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Security\Exceptions\SecurityException;
use App\Domain\Security\Models\SecurityIncident;
use App\Domain\Security\Services\SecurityService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Security & incident module (registry `security_incident`): investigation
 * lifecycle, entitlement gate and cross-tenant isolation.
 */
class SecurityIncidentTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): SecurityService
    {
        return app(SecurityService::class);
    }

    public function test_incident_lifecycle_and_reference(): void
    {
        $tenant = $this->makeTenant('sec_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $incident = $svc->logIncident(['title' => 'Lost key card', 'type' => 'security_breach', 'severity' => 'moderate']);

            $this->assertSame('IR-00001', $incident->reference);
            $this->assertSame('reported', $incident->status);

            $svc->transition($incident, 'investigating');
            $svc->transition($incident, 'resolved', ['action_taken' => 'Re-keyed the lock']);
            $incident->refresh();
            $this->assertSame('resolved', $incident->status);
            $this->assertNotNull($incident->resolved_at);
            $this->assertSame('Re-keyed the lock', $incident->action_taken);

            $svc->transition($incident, 'closed');
            $this->assertSame('closed', $incident->refresh()->status);

            // Closed is terminal.
            $this->expectException(SecurityException::class);
            $svc->transition($incident, 'investigating');
        });
    }

    public function test_incidents_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('sec_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->logIncident(['title' => 'Confidential'])->id;
        });

        $tenantB = $this->makeTenant('sec_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(SecurityIncident::query()->find($id));
            $this->assertSame(0, SecurityIncident::query()->count());
        });

        $this->assertNotNull(SecurityIncident::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/security')->assertOk()->assertSee('incidents');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'security_incident'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'security_incident');
    }
}
