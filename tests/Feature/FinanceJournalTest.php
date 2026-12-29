<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Finance\Exceptions\FinanceException;
use App\Domain\Finance\Exceptions\PeriodLockedException;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Finance\Services\PeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * FIN-04 / FIN-06 — journals must balance, post once per source, and are
 * rejected when their business date falls in a locked period.
 */
class FinanceJournalTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private LedgerService $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = app(LedgerService::class);
    }

    public function test_balanced_entry_posts_and_is_idempotent(): void
    {
        $tenant = $this->makeTenant('acct_a');

        $this->withinTenant($tenant, function () {
            $entry = $this->ledger->post('adjustment', null, 'Opening float', Carbon::parse('2027-01-05'), 'k1', [
                ['account' => '1000', 'debit' => 100000],
                ['account' => '4100', 'credit' => 100000],
            ]);

            $this->assertTrue($entry->balances());

            // Replaying the same source_key posts no second entry.
            $again = $this->ledger->post('adjustment', null, 'Opening float', Carbon::parse('2027-01-05'), 'k1', [
                ['account' => '1000', 'debit' => 100000],
                ['account' => '4100', 'credit' => 100000],
            ]);

            $this->assertSame($entry->id, $again->id);
            $this->assertSame(1, JournalEntry::query()->count());
        });
    }

    public function test_unbalanced_entry_is_rejected(): void
    {
        $tenant = $this->makeTenant('acct_b');

        $this->withinTenant($tenant, function () {
            $this->expectException(FinanceException::class);
            $this->ledger->post('adjustment', null, 'Bad', Carbon::parse('2027-01-05'), 'bad', [
                ['account' => '1000', 'debit' => 100],
                ['account' => '4100', 'credit' => 90],
            ]);
        });
    }

    public function test_locked_period_rejects_backdated_posting(): void
    {
        $tenant = $this->makeTenant('acct_c');

        $this->withinTenant($tenant, function () {
            $periods = app(PeriodService::class);
            $jan = $periods->ensureMonth(Carbon::parse('2027-01-15'));
            $periods->lock($jan, 'Month-end close');

            // January is locked.
            try {
                $this->ledger->post('adjustment', null, 'Backdated', Carbon::parse('2027-01-20'), 'late', [
                    ['account' => '1000', 'debit' => 500],
                    ['account' => '4100', 'credit' => 500],
                ]);
                $this->fail('Expected a locked-period rejection.');
            } catch (PeriodLockedException) {
                // expected
            }

            // February is open.
            $feb = $this->ledger->post('adjustment', null, 'Current', Carbon::parse('2027-02-02'), 'ok', [
                ['account' => '1000', 'debit' => 500],
                ['account' => '4100', 'credit' => 500],
            ]);
            $this->assertTrue($feb->balances());

            // Reopen January and the posting now succeeds.
            $periods->reopen($jan->refresh(), 'Correction approved');
            $late = $this->ledger->post('adjustment', null, 'Backdated', Carbon::parse('2027-01-20'), 'late', [
                ['account' => '1000', 'debit' => 500],
                ['account' => '4100', 'credit' => 500],
            ]);
            $this->assertTrue($late->balances());
        });
    }
}
