<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Services;

use App\Domain\Finance\Models\JournalLine;
use App\Domain\Finance\Models\LedgerAccount;
use Illuminate\Support\Carbon;

/**
 * Business-intelligence read model. Runs inside the active tenant context and
 * reads only through tenant-scoped Eloquent models, so every figure is for the
 * active tenant alone (BI never sees another tenant's data). Persists nothing.
 */
class AnalyticsService
{
    /**
     * Net movement per ledger-account type within a period, in the type's
     * natural direction (revenue/liability/tax = credit−debit; asset/expense =
     * debit−credit).
     *
     * @return array<string, int>
     */
    public function totalsByAccountType(Carbon $from, Carbon $to): array
    {
        $rows = JournalLine::query()
            ->join('ledger_accounts', 'journal_lines.ledger_account_id', '=', 'ledger_accounts.id')
            ->whereIn('journal_entry_id', function ($q) use ($from, $to) {
                $q->select('id')->from('journal_entries')
                    ->whereColumn('journal_entries.tenant_id', 'journal_lines.tenant_id')
                    ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()]);
            })
            ->selectRaw('ledger_accounts.type AS t, COALESCE(SUM(journal_lines.debit_minor),0) AS d, COALESCE(SUM(journal_lines.credit_minor),0) AS c')
            ->groupBy('ledger_accounts.type')
            ->get();

        $debitNormal = ['asset', 'expense'];
        $out = [];
        foreach ($rows as $r) {
            $out[$r->t] = in_array($r->t, $debitNormal, true)
                ? (int) $r->d - (int) $r->c
                : (int) $r->c - (int) $r->d;
        }

        return $out;
    }

    /** @return array{revenue_minor: int, expense_minor: int, net_minor: int, period: array{from: string, to: string}} */
    public function profitAndLoss(Carbon $from, Carbon $to): array
    {
        $totals = $this->totalsByAccountType($from, $to);
        $revenue = $totals['revenue'] ?? 0;
        $expense = $totals['expense'] ?? 0;

        return [
            'revenue_minor' => $revenue,
            'expense_minor' => $expense,
            'net_minor' => $revenue - $expense,
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ];
    }

    /**
     * Revenue by individual ledger account (code + name) within a period.
     *
     * @return array<int, array{code: string, name: string, amount_minor: int}>
     */
    public function revenueByAccount(Carbon $from, Carbon $to): array
    {
        $accounts = LedgerAccount::query()->where('type', 'revenue')->orderBy('code')->get();
        $rows = [];
        foreach ($accounts as $account) {
            $agg = JournalLine::query()
                ->where('ledger_account_id', $account->id)
                ->whereIn('journal_entry_id', function ($q) use ($from, $to) {
                    $q->select('id')->from('journal_entries')
                        ->whereColumn('journal_entries.tenant_id', 'journal_lines.tenant_id')
                        ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()]);
                })
                ->selectRaw('COALESCE(SUM(credit_minor),0) - COALESCE(SUM(debit_minor),0) AS amt')
                ->value('amt');
            $amount = (int) ($agg ?? 0);
            if ($amount !== 0) {
                $rows[] = ['code' => $account->code, 'name' => $account->name, 'amount_minor' => $amount];
            }
        }

        return $rows;
    }
}
