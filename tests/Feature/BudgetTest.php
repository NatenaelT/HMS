<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Budget\Exceptions\BudgetException;
use App\Domain\Budget\Models\Budget;
use App\Domain\Budget\Services\BudgetService;
use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Finance\Models\AccountingPeriod;
use App\Domain\Finance\Models\LedgerAccount;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Budget & Cost Control module (registry `budget_cost_control`): budgets scoped
 * to a period, live GL-sourced actuals and variance, entitlement gate and
 * cross-tenant isolation.
 */
class BudgetTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): BudgetService
    {
        return app(BudgetService::class);
    }

    private function seedAccount(string $code, string $name, string $type): LedgerAccount
    {
        return LedgerAccount::create(['code' => $code, 'name' => $name, 'type' => $type]);
    }

    private function period(): AccountingPeriod
    {
        return AccountingPeriod::create([
            'label' => '2027-01',
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
            'status' => 'open',
        ]);
    }

    public function test_variance_reads_actuals_live_from_the_ledger(): void
    {
        $tenant = $this->makeTenant('bud_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $period = $this->period();
            $expense = $this->seedAccount('5000', 'Cost of goods', 'expense');
            $cash = $this->seedAccount('1000', 'Cash', 'asset');

            $budget = $svc->createBudget($period, 'Jan opex');
            $svc->setLine($budget, $expense, 100000); // budget 1,000.00

            // Post 600.00 of actual expense inside the period.
            app(LedgerService::class)->post('adjustment', null, 'Jan purchase', Carbon::parse('2027-01-10'), 'bud-a-1', [
                ['account' => $expense->code, 'debit' => 60000],
                ['account' => $cash->code, 'credit' => 60000],
            ]);
            // Post 999.00 OUTSIDE the period — must be ignored.
            app(LedgerService::class)->post('adjustment', null, 'Feb purchase', Carbon::parse('2027-02-05'), 'bud-a-2', [
                ['account' => $expense->code, 'debit' => 99900],
                ['account' => $cash->code, 'credit' => 99900],
            ]);

            $rows = $svc->varianceReport($budget);
            $this->assertCount(1, $rows);
            $this->assertSame(100000, $rows[0]['budgeted_minor']);
            $this->assertSame(60000, $rows[0]['actual_minor']); // only the in-period posting
            $this->assertSame(40000, $rows[0]['variance_minor']); // 1,000 - 600
            $this->assertSame(60.0, $rows[0]['utilisation_pct']);
        });
    }

    public function test_closed_budget_rejects_line_changes_and_bad_amounts(): void
    {
        $tenant = $this->makeTenant('bud_b');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $acct = $this->seedAccount('5100', 'Salaries', 'expense');
            $budget = $svc->createBudget($this->period(), 'Payroll');

            try {
                $svc->setLine($budget, $acct, -5);
                $this->fail('Expected rejection of a negative budgeted amount.');
            } catch (BudgetException) {
            }

            $svc->setStatus($budget, 'closed');
            $this->expectException(BudgetException::class);
            $svc->setLine($budget, $acct, 1000);
        });
    }

    public function test_budgets_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('bud_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->createBudget($this->period(), 'Secret plan')->id;
        });

        $tenantB = $this->makeTenant('bud_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(Budget::query()->find($id));
            $this->assertSame(0, Budget::query()->count());
        });

        $this->assertNotNull(Budget::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/budgets')->assertOk()->assertSee('Budget');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'budget_cost_control'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'budget_cost_control');
    }
}
