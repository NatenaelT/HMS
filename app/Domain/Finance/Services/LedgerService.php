<?php

declare(strict_types=1);

namespace App\Domain\Finance\Services;

use App\Domain\Finance\ChartOfAccounts;
use App\Domain\Finance\Exceptions\FinanceException;
use App\Domain\Finance\Exceptions\PeriodLockedException;
use App\Domain\Finance\Models\AccountingPeriod;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Finance\Models\LedgerAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Double-entry posting (FIN-04). Every entry must balance (Σdebit = Σcredit > 0),
 * is immutable once posted, idempotent on source_key, and rejected if its
 * business date falls in a locked period (FIN-06). The chart of accounts is
 * provisioned lazily from defaults (FIN-01) and remains editable.
 */
class LedgerService
{
    /** @var array<string, LedgerAccount> */
    private array $cache = [];

    public function account(string $code): LedgerAccount
    {
        if (isset($this->cache[$code])) {
            return $this->cache[$code];
        }

        $account = LedgerAccount::query()->where('code', $code)->first();

        if ($account === null) {
            $default = ChartOfAccounts::defaults()[$code] ?? null;
            if ($default === null) {
                throw new FinanceException("Unknown ledger account: {$code}");
            }
            $account = LedgerAccount::create(['code' => $code, 'name' => $default['name'], 'type' => $default['type']]);
        }

        return $this->cache[$code] = $account;
    }

    /**
     * Post a balanced journal entry.
     *
     * @param  array<int, array{account: string, debit?: int, credit?: int}>  $lines
     */
    public function post(string $sourceType, ?int $sourceId, string $description, Carbon $businessDate, string $sourceKey, array $lines): JournalEntry
    {
        return DB::transaction(function () use ($sourceType, $sourceId, $description, $businessDate, $sourceKey, $lines) {
            $existing = JournalEntry::query()->where('source_key', $sourceKey)->first();
            if ($existing) {
                return $existing; // idempotent (FIN-04)
            }

            $debits = 0;
            $credits = 0;
            foreach ($lines as $line) {
                $debits += (int) ($line['debit'] ?? 0);
                $credits += (int) ($line['credit'] ?? 0);
            }

            if ($debits !== $credits || $debits <= 0) {
                throw new FinanceException("Journal entry does not balance (debit {$debits} vs credit {$credits}).");
            }

            $this->assertPeriodOpen($businessDate);

            $entry = JournalEntry::create([
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'description' => $description,
                'business_date' => $businessDate->toDateString(),
                'source_key' => $sourceKey,
                'posted_at' => now(),
            ]);

            foreach ($lines as $line) {
                $entry->lines()->create([
                    'ledger_account_id' => $this->account($line['account'])->id,
                    'debit_minor' => (int) ($line['debit'] ?? 0),
                    'credit_minor' => (int) ($line['credit'] ?? 0),
                ]);
            }

            return $entry;
        });
    }

    private function assertPeriodOpen(Carbon $businessDate): void
    {
        $locked = AccountingPeriod::query()
            ->where('status', 'locked')
            ->whereDate('start_date', '<=', $businessDate->toDateString())
            ->whereDate('end_date', '>=', $businessDate->toDateString())
            ->exists();

        if ($locked) {
            throw new PeriodLockedException("Period containing {$businessDate->toDateString()} is locked; backdated postings are rejected.");
        }
    }
}
