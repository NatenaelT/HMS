<?php

declare(strict_types=1);

namespace App\Domain\Budget\Services;

use App\Domain\Access\Audit;
use App\Domain\Budget\Exceptions\BudgetException;
use App\Domain\Budget\Models\Budget;
use App\Domain\Budget\Models\BudgetLine;
use App\Domain\Finance\Models\AccountingPeriod;
use App\Domain\Finance\Models\JournalLine;
use App\Domain\Finance\Models\LedgerAccount;

/**
 * Budget & cost-control domain service. Runs inside the active tenant context.
 * Budgeted figures are entered per ledger account; actuals are read live from
 * posted GL journal lines dated within the budget's accounting period, so the
 * variance report always reconciles to the books.
 */
class BudgetService
{
    /** Account types whose natural (favourable) balance is a debit. */
    private const DEBIT_NORMAL = ['asset', 'expense'];

    public function createBudget(AccountingPeriod $period, string $name, ?string $notes = null): Budget
    {
        $budget = Budget::create([
            'accounting_period_id' => $period->id,
            'name' => $name,
            'status' => 'draft',
            'notes' => $notes,
        ]);

        Audit::record('budget.created', $budget->tenant_id, 'budget', (string) $budget->id, null, [
            'name' => $name, 'period' => $period->label,
        ]);

        return $budget;
    }

    /** Set (or update) the budgeted amount for one ledger account on a budget. */
    public function setLine(Budget $budget, LedgerAccount $account, int $budgetedMinor): BudgetLine
    {
        if ($budget->status === 'closed') {
            throw new BudgetException('Cannot change lines on a closed budget.');
        }
        if ($budgetedMinor < 0) {
            throw new BudgetException('Budgeted amount cannot be negative.');
        }

        $line = BudgetLine::updateOrCreate(
            ['budget_id' => $budget->id, 'ledger_account_id' => $account->id],
            ['budgeted_minor' => $budgetedMinor],
        );

        Audit::record('budget.line.set', $budget->tenant_id, 'budget_line', (string) $line->id, null, [
            'account' => $account->code, 'budgeted_minor' => $budgetedMinor,
        ]);

        return $line;
    }

    public function setStatus(Budget $budget, string $status): Budget
    {
        if (! in_array($status, Budget::STATUSES, true)) {
            throw new BudgetException('Invalid budget status.');
        }
        $budget->update(['status' => $status]);
        Audit::record('budget.status', $budget->tenant_id, 'budget', (string) $budget->id, null, ['status' => $status]);

        return $budget;
    }

    /**
     * The posted actual for one ledger account within the budget's period,
     * expressed in the account's natural (favourable) direction.
     */
    public function actualMinor(Budget $budget, LedgerAccount $account): int
    {
        $period = $budget->period;

        $agg = JournalLine::query()
            ->where('ledger_account_id', $account->id)
            ->whereIn('journal_entry_id', function ($q) use ($period) {
                $q->select('id')->from('journal_entries')
                    ->whereColumn('journal_entries.tenant_id', 'journal_lines.tenant_id')
                    ->whereBetween('business_date', [$period->start_date->toDateString(), $period->end_date->toDateString()]);
            })
            ->selectRaw('COALESCE(SUM(debit_minor),0) AS d, COALESCE(SUM(credit_minor),0) AS c')
            ->first();

        $debit = (int) ($agg->d ?? 0);
        $credit = (int) ($agg->c ?? 0);

        return in_array($account->type, self::DEBIT_NORMAL, true)
            ? $debit - $credit
            : $credit - $debit;
    }

    /**
     * A variance row per budget line: budgeted, posted actual, and the variance
     * (budgeted − actual) with a utilisation percentage.
     *
     * @return array<int, array{account: LedgerAccount, budgeted_minor: int, actual_minor: int, variance_minor: int, utilisation_pct: float}>
     */
    public function varianceReport(Budget $budget): array
    {
        $rows = [];
        foreach ($budget->lines()->with('account')->get() as $line) {
            $account = $line->account;
            $budgeted = (int) $line->budgeted_minor;
            $actual = $this->actualMinor($budget, $account);
            $rows[] = [
                'account' => $account,
                'budgeted_minor' => $budgeted,
                'actual_minor' => $actual,
                'variance_minor' => $budgeted - $actual,
                'utilisation_pct' => $budgeted > 0 ? round($actual / $budgeted * 100, 1) : 0.0,
            ];
        }

        return $rows;
    }

    /** @return array{budgeted_minor: int, actual_minor: int, variance_minor: int} */
    public function totals(Budget $budget): array
    {
        $rows = $this->varianceReport($budget);

        return [
            'budgeted_minor' => array_sum(array_column($rows, 'budgeted_minor')),
            'actual_minor' => array_sum(array_column($rows, 'actual_minor')),
            'variance_minor' => array_sum(array_column($rows, 'variance_minor')),
        ];
    }
}
