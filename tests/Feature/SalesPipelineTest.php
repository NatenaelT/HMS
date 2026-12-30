<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Sales\Models\Lead;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\SalesPipelineService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Spec §27, §28 — Betanor's sales pipeline: lead → opportunity → quotation →
 * won → provisioned tenant. Platform-global, server-priced, guarded transitions,
 * idempotent conversion.
 */
class SalesPipelineTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private SalesPipelineService $pipeline;

    private string $adminBase = 'http://hospitality-admin.betanor.et';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->pipeline = app(SalesPipelineService::class);
    }

    private function admin(): User
    {
        return User::where('email', 'platform@betanor.test')->firstOrFail();
    }

    private function wonOpportunity(): Opportunity
    {
        $version = PlanVersion::where('state', 'published')->firstOrFail();
        $lead = $this->pipeline->createLead(['company_name' => 'Blue Nile Hotels', 'email' => 'ops@bluenile.test']);
        $this->pipeline->qualifyLead($lead);
        $opp = $this->pipeline->openOpportunity($lead, ['estimated_value_minor' => 500000, 'plan_version_id' => $version->id]);
        $this->pipeline->advanceStage($opp, 'quotation');
        $this->pipeline->advanceStage($opp, 'negotiation');

        return $this->pipeline->markWon($opp);
    }

    public function test_quotation_total_is_computed_on_the_server(): void
    {
        $version = PlanVersion::where('state', 'published')->firstOrFail();
        $lead = $this->pipeline->createLead(['company_name' => 'Rift Valley Resorts']);
        $this->pipeline->qualifyLead($lead);
        $opp = $this->pipeline->openOpportunity($lead, ['plan_version_id' => $version->id]);

        $quote = $this->pipeline->createQuotation($opp, [
            ['label' => 'Annual platform fee', 'quantity' => 1, 'unit_minor' => 1200000],
            ['label' => 'Extra POS terminals', 'quantity' => 3, 'unit_minor' => 30000],
        ], discountMinor: 90000);

        // 1,200,000 + 90,000 = 1,290,000 subtotal; minus 90,000 discount.
        $this->assertSame(1290000, $quote->subtotal_minor);
        $this->assertSame(90000, $quote->discount_minor);
        $this->assertSame(1200000, $quote->total_minor);
    }

    public function test_full_pipeline_converts_a_won_opportunity_to_a_tenant(): void
    {
        $opp = $this->wonOpportunity();
        $this->assertTrue($opp->isWon());
        $this->assertFalse($opp->isConverted());

        $tenant = $this->pipeline->convertToTenant($opp, [
            'slug' => 'blue-nile', 'owner_email' => 'owner@bluenile.test', 'owner_name' => 'Blue Nile Owner',
        ], $this->admin()->id);

        $this->assertInstanceOf(Tenant::class, $tenant);
        $this->assertSame($tenant->id, $opp->refresh()->tenant_id);
        $this->assertSame('converted', $opp->lead->refresh()->status);
        $this->assertDatabaseHas('tenants', ['id' => $tenant->id, 'slug' => 'blue-nile']);
    }

    public function test_conversion_is_idempotent(): void
    {
        $opp = $this->wonOpportunity();
        $first = $this->pipeline->convertToTenant($opp, ['slug' => 'idem-co', 'owner_email' => 'o@idem.test'], $this->admin()->id);
        $second = $this->pipeline->convertToTenant($opp->refresh(), ['slug' => 'idem-co', 'owner_email' => 'o@idem.test'], $this->admin()->id);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Tenant::where('slug', 'idem-co')->count());
    }

    public function test_cannot_convert_before_won(): void
    {
        $lead = $this->pipeline->createLead(['company_name' => 'Too Early Co']);
        $this->pipeline->qualifyLead($lead);
        $opp = $this->pipeline->openOpportunity($lead, []);

        $this->expectException(SalesException::class);
        $this->pipeline->convertToTenant($opp, ['slug' => 'too-early'], $this->admin()->id);
    }

    public function test_opportunity_requires_a_qualified_lead(): void
    {
        $lead = $this->pipeline->createLead(['company_name' => 'Unqualified Co']); // status new
        $this->expectException(SalesException::class);
        $this->pipeline->openOpportunity($lead, []);
    }

    public function test_invalid_stage_transition_is_rejected(): void
    {
        $lead = $this->pipeline->createLead(['company_name' => 'Skip Co']);
        $this->pipeline->qualifyLead($lead);
        $opp = $this->pipeline->openOpportunity($lead, []);

        // prospecting cannot jump straight to won.
        $this->expectException(SalesException::class);
        $this->pipeline->advanceStage($opp, 'won');
    }

    public function test_crm_page_is_platform_gated(): void
    {
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/sales')->assertOk();

        $tenant = $this->makeTenant('gatecheck');
        $owner = $this->makeMember($tenant, 'tenant_owner');
        $this->actingAs($owner)->get($this->adminBase.'/platform/sales')->assertForbidden();
    }
}
