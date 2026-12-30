<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Compliance\Exceptions\ComplianceException;
use App\Domain\Compliance\Models\ComplianceAudit;
use App\Domain\Compliance\Services\ComplianceService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Quality & Compliance module (registry `quality_compliance`): audit lifecycle
 * with scoring, entitlement gate and cross-tenant isolation.
 */
class ComplianceAuditTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    public function test_audit_lifecycle_records_score_and_completion(): void
    {
        $tenant = $this->makeTenant('qa_a');

        $this->withinTenant($tenant, function () {
            $svc = app(ComplianceService::class);
            $audit = $svc->scheduleAudit(['title' => 'Kitchen hygiene', 'type' => 'internal']);
            $this->assertSame('QA-00001', $audit->reference);

            $svc->transition($audit, 'in_progress');
            $svc->transition($audit, 'passed', ['score' => 92, 'findings' => 'Minor labelling gap']);
            $audit->refresh();

            $this->assertSame('passed', $audit->status);
            $this->assertSame(92, $audit->score);
            $this->assertNotNull($audit->completed_at);

            // Illegal jump is rejected.
            $this->expectException(ComplianceException::class);
            $svc->transition($audit, 'scheduled');
        });
    }

    public function test_audits_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('qa_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = app(ComplianceService::class)->scheduleAudit(['title' => 'Confidential audit'])->id;
        });

        $tenantB = $this->makeTenant('qa_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(ComplianceAudit::query()->find($id));
            $this->assertSame(0, ComplianceAudit::query()->count());
        });

        $this->assertNotNull(ComplianceAudit::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/compliance')->assertOk()->assertSee('compliance');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'quality_compliance'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'quality_compliance');
    }
}
