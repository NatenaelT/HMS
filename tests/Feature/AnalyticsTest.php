<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Analytics\Services\AnalyticsService;
use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * BI & Analytics module (registry `bi_analytics`): GL-sourced P&L, period
 * filtering, entitlement gate and cross-tenant isolation (BI must never surface
 * another tenant's figures).
 */
class AnalyticsTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): AnalyticsService
    {
        return app(AnalyticsService::class);
    }

    private function postSale(string $date, int $revenue): void
    {
        app(LedgerService::class)->post('pos_order', null, 'Sale', Carbon::parse($date), 'an-'.$date.'-'.$revenue, [
            ['account' => '1000', 'debit' => $revenue],
            ['account' => '4100', 'credit' => $revenue],
        ]);
    }

    public function test_pnl_reads_from_the_ledger_within_the_period(): void
    {
        $tenant = $this->makeTenant('an_a');

        $this->withinTenant($tenant, function () {
            $this->postSale('2027-01-10', 50000);  // in period
            $this->postSale('2027-01-20', 25000);  // in period
            $this->postSale('2027-02-02', 99000);  // out of period

            $pnl = $this->service()->profitAndLoss(Carbon::parse('2027-01-01'), Carbon::parse('2027-01-31'));
            $this->assertSame(75000, $pnl['revenue_minor']); // only January
            $this->assertSame(75000, $pnl['net_minor']);

            $byAccount = $this->service()->revenueByAccount(Carbon::parse('2027-01-01'), Carbon::parse('2027-01-31'));
            $this->assertSame('4100', $byAccount[0]['code']);
            $this->assertSame(75000, $byAccount[0]['amount_minor']);
        });
    }

    public function test_analytics_never_surface_another_tenants_figures(): void
    {
        $tenantA = $this->makeTenant('an_owner');
        $this->withinTenant($tenantA, function () {
            $this->postSale('2027-01-10', 500000);
        });

        $tenantB = $this->makeTenant('an_rival');
        $this->withinTenant($tenantB, function () {
            $pnl = $this->service()->profitAndLoss(Carbon::parse('2027-01-01'), Carbon::parse('2027-01-31'));
            $this->assertSame(0, $pnl['revenue_minor']); // tenant B sees nothing of tenant A
            $this->assertSame([], $this->service()->revenueByAccount(Carbon::parse('2027-01-01'), Carbon::parse('2027-01-31')));
        });
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/analytics')->assertOk()->assertSee('Business intelligence');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'bi_analytics'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'bi_analytics');
    }
}
