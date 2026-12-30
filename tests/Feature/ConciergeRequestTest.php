<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Concierge\Exceptions\ConciergeException;
use App\Domain\Concierge\Models\ConciergeRequest;
use App\Domain\Concierge\Services\ConciergeService;
use App\Domain\Hr\Models\Employee;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Concierge module (registry `concierge`): request lifecycle, assignment,
 * entitlement gate and cross-tenant isolation.
 */
class ConciergeRequestTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): ConciergeService
    {
        return app(ConciergeService::class);
    }

    public function test_request_gets_reference_assigns_and_completes(): void
    {
        $tenant = $this->makeTenant('concierge_a');

        $this->withinTenant($tenant, function () use ($tenant) {
            $svc = $this->service();
            $req = $svc->logRequest(['title' => 'Airport pickup', 'category' => 'transport', 'priority' => 'high']);
            $this->assertSame('CG-00001', $req->reference);
            $this->assertSame('open', $req->status);

            $emp = Employee::create(['tenant_id' => $tenant->id, 'name' => 'Sara']);
            $svc->assign($req, $emp);
            $req->refresh();
            $this->assertSame('in_progress', $req->status);
            $this->assertSame($emp->id, $req->assigned_to);

            $svc->transition($req, 'completed');
            $req->refresh();
            $this->assertSame('completed', $req->status);
            $this->assertNotNull($req->completed_at);

            // Completed is terminal.
            $this->expectException(ConciergeException::class);
            $svc->transition($req, 'open');
        });
    }

    public function test_requests_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('concierge_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->logRequest(['title' => 'Secret request'])->id;
        });

        $tenantB = $this->makeTenant('concierge_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(ConciergeRequest::query()->find($id));
            $this->assertSame(0, ConciergeRequest::query()->count());
        });

        $this->assertNotNull(ConciergeRequest::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/concierge')->assertOk()->assertSee('Concierge');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'concierge'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'concierge');
    }
}
