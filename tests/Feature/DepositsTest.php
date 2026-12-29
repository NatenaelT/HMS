<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Deposits\Exceptions\DepositException;
use App\Domain\Deposits\Models\Deposit;
use App\Domain\Deposits\Services\DepositService;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Finance\Models\JournalLine;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 9 — deposits held against a reservation/event: paid balance tracks
 * transactions, overpayment and over-refund are blocked, payments are
 * idempotent, and (with the finance entitlement) each movement posts to the
 * 'Deposits held' liability — never revenue.
 */
class DepositsTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    private function deposit(Tenant $tenant, int $required): Deposit
    {
        return app(DepositService::class)->require(Deposit::HOLDER_EVENT, 1, $required);
    }

    public function test_payment_tracks_balance_and_satisfies_when_full(): void
    {
        $tenant = $this->makeTenant('dep_a');

        $this->withinTenant($tenant, function () use ($tenant) {
            $svc = app(DepositService::class);
            $deposit = $this->deposit($tenant, 10000);

            $svc->pay($deposit, 4000, 'cash', 'p:1');
            $this->assertSame(4000, $svc->paid($deposit));
            $this->assertFalse($svc->isSatisfied($deposit));
            $this->assertSame('partial', $deposit->fresh()->status);

            $svc->pay($deposit, 6000, 'cash', 'p:2');
            $this->assertTrue($svc->isSatisfied($deposit));
            $this->assertSame('held', $deposit->fresh()->status);
        });
    }

    public function test_overpayment_is_rejected(): void
    {
        $tenant = $this->makeTenant('dep_b');

        $this->withinTenant($tenant, function () use ($tenant) {
            $svc = app(DepositService::class);
            $deposit = $this->deposit($tenant, 5000);

            $this->expectException(DepositException::class);
            $svc->pay($deposit, 6000, 'cash', 'p:over');
        });
    }

    public function test_payment_is_idempotent_on_source_key(): void
    {
        $tenant = $this->makeTenant('dep_c');

        $this->withinTenant($tenant, function () use ($tenant) {
            $svc = app(DepositService::class);
            $deposit = $this->deposit($tenant, 5000);

            $svc->pay($deposit, 2000, 'cash', 'p:1');
            $svc->pay($deposit, 2000, 'cash', 'p:1'); // replay

            $this->assertSame(2000, $svc->paid($deposit));
        });
    }

    public function test_refund_cannot_exceed_held(): void
    {
        $tenant = $this->makeTenant('dep_d');

        $this->withinTenant($tenant, function () use ($tenant) {
            $svc = app(DepositService::class);
            $deposit = $this->deposit($tenant, 5000);
            $svc->pay($deposit, 3000, 'cash', 'p:1');

            $this->expectException(DepositException::class);
            $svc->refund($deposit, 4000, 'cash', 'r:1');
        });
    }

    public function test_payment_posts_to_deposits_held_liability_not_revenue(): void
    {
        $tenant = $this->makeTenant('dep_e');
        $version = Plan::where('key', 'hotel_pro')->first()->versions()->where('version', 1)->first(); // has finance

        $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);

            $svc = app(DepositService::class);
            $deposit = $this->deposit($tenant, 10000);
            $svc->pay($deposit, 10000, 'cash', 'p:1');

            $entry = JournalEntry::query()->where('source_type', 'deposit')->firstOrFail();
            $lines = JournalLine::query()->where('journal_entry_id', $entry->id)->get();

            // Credit side must be the liability account (2200), not a revenue account.
            $creditAccounts = $lines->where('credit_minor', '>', 0)
                ->map(fn ($l) => $l->account->code)->all();
            $this->assertContains('2200', $creditAccounts);
            $this->assertSame(10000, (int) $lines->sum('credit_minor'));
            $this->assertSame(10000, (int) $lines->sum('debit_minor'));
        });
    }
}
