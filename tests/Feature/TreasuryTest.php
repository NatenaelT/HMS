<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Treasury\Exceptions\TreasuryException;
use App\Domain\Treasury\Models\TreasuryAccount;
use App\Domain\Treasury\Services\TreasuryService;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Cash & Treasury module (registry `cash_treasury`): balances, transfers,
 * entitlement gate and cross-tenant isolation.
 */
class TreasuryTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): TreasuryService
    {
        return app(TreasuryService::class);
    }

    public function test_balance_reflects_opening_plus_movements_and_transfers(): void
    {
        $tenant = $this->makeTenant('tre_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $cash = $svc->openAccount(['name' => 'Front cash', 'type' => 'cash', 'opening_balance_minor' => 100000]);
            $bank = $svc->openAccount(['name' => 'CBE', 'type' => 'bank']);

            $svc->recordTransaction($cash, ['direction' => 'in', 'amount_minor' => 50000]);
            $svc->recordTransaction($cash, ['direction' => 'out', 'amount_minor' => 20000]);
            $this->assertSame(130000, $cash->balanceMinor()); // 100000 + 50000 - 20000

            $svc->transfer($cash, $bank, 30000);
            $this->assertSame(100000, $cash->fresh()->balanceMinor()); // 130000 - 30000
            $this->assertSame(30000, $bank->fresh()->balanceMinor());
        });
    }

    public function test_transfer_to_same_account_and_bad_amount_are_rejected(): void
    {
        $tenant = $this->makeTenant('tre_b');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $a = $svc->openAccount(['name' => 'A']);

            try {
                $svc->transfer($a, $a, 1000);
                $this->fail('Expected rejection of same-account transfer.');
            } catch (TreasuryException) {
            }

            $this->expectException(TreasuryException::class);
            $svc->recordTransaction($a, ['direction' => 'in', 'amount_minor' => 0]);
        });
    }

    public function test_accounts_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('tre_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->openAccount(['name' => 'Secret vault', 'opening_balance_minor' => 999])->id;
        });

        $tenantB = $this->makeTenant('tre_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(TreasuryAccount::query()->find($id));
            $this->assertSame(0, TreasuryAccount::query()->count());
        });

        $this->assertNotNull(TreasuryAccount::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/treasury')->assertOk()->assertSee('treasury');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'cash_treasury'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'cash_treasury');
    }
}
