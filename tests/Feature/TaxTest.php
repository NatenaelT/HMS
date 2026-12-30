<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Finance\Models\AccountingPeriod;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Tax\Exceptions\TaxException;
use App\Domain\Tax\Models\TaxFiling;
use App\Domain\Tax\Services\TaxService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Tax & Fiscal module (registry `tax_fiscal`): rate maths, GL reconciliation,
 * filing lifecycle, entitlement gate and cross-tenant isolation.
 */
class TaxTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): TaxService
    {
        return app(TaxService::class);
    }

    private function period(): AccountingPeriod
    {
        return AccountingPeriod::create([
            'label' => '2027-01', 'start_date' => '2027-01-01',
            'end_date' => '2027-01-31', 'status' => 'open',
        ]);
    }

    public function test_rate_computes_tax_in_minor_units(): void
    {
        $tenant = $this->makeTenant('tax_a');

        $this->withinTenant($tenant, function () {
            $rate = $this->service()->addRate(['code' => 'VAT15', 'name' => 'VAT 15%', 'kind' => 'vat', 'rate_bps' => 1500]);
            // 15% of 2,000.00 = 300.00
            $this->assertSame(30000, $rate->taxOnMinor(200000));
        });
    }

    public function test_ledger_tax_payable_reconciles_within_period(): void
    {
        $tenant = $this->makeTenant('tax_b');

        $this->withinTenant($tenant, function () {
            $period = $this->period();

            // Recognise 300.00 output VAT in the period: Dr cash 2,300 / Cr revenue 2,000 / Cr tax payable 300.
            app(LedgerService::class)->post('pos_order', null, 'Sale', Carbon::parse('2027-01-12'), 'tax-b-1', [
                ['account' => '1000', 'debit' => 230000],
                ['account' => '4100', 'credit' => 200000],
                ['account' => '2100', 'credit' => 30000],
            ]);
            // Out-of-period VAT must not count.
            app(LedgerService::class)->post('pos_order', null, 'Feb sale', Carbon::parse('2027-02-02'), 'tax-b-2', [
                ['account' => '1000', 'debit' => 115000],
                ['account' => '4100', 'credit' => 100000],
                ['account' => '2100', 'credit' => 15000],
            ]);

            $this->assertSame(30000, $this->service()->ledgerTaxPayableMinor($period));
        });
    }

    public function test_filing_lifecycle_enforces_order(): void
    {
        $tenant = $this->makeTenant('tax_c');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $filing = $svc->createFiling($this->period(), 'vat', 200000, 30000, 'Q1');
            $this->assertSame('draft', $filing->status);

            $svc->markFiled($filing);
            $this->assertSame('filed', $filing->fresh()->status);

            $svc->markPaid($filing);
            $this->assertSame('paid', $filing->fresh()->status);

            // Can't file an already-paid return.
            $this->expectException(TaxException::class);
            $svc->markFiled($filing->fresh());
        });
    }

    public function test_filings_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('tax_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->createFiling($this->period(), 'vat', 100, 15)->id;
        });

        $tenantB = $this->makeTenant('tax_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(TaxFiling::query()->find($id));
            $this->assertSame(0, TaxFiling::query()->count());
        });

        $this->assertNotNull(TaxFiling::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/tax')->assertOk()->assertSee('Tax');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'tax_fiscal'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'tax_fiscal');
    }
}
