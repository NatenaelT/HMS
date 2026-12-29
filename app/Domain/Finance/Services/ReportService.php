<?php

declare(strict_types=1);

namespace App\Domain\Finance\Services;

use App\Domain\Finance\Models\JournalLine;
use App\Domain\Finance\Models\SupplierInvoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Finance reports off the subledger (FIN-07, RPT-01). All queries run through the
 * tenant-scoped models, so a report can never return another tenant's rows
 * (AT-10). Sums reconcile to the journal by construction.
 */
class ReportService
{
    /** @return Collection<int, array{date: string, revenue_minor: int, tax_minor: int}> */
    public function dailyRevenue(Carbon $from, Carbon $to): Collection
    {
        return $this->linesBetween($from, $to)
            ->get(['journal_entries.business_date', 'ledger_accounts.type', 'journal_lines.credit_minor', 'journal_lines.debit_minor'])
            ->groupBy(fn ($r) => Carbon::parse($r->business_date)->toDateString())
            ->map(function ($rows, $date) {
                $revenue = (int) $rows->where('type', 'revenue')->sum('credit_minor');
                $tax = (int) $rows->where('type', 'tax')->sum('credit_minor');

                return ['date' => $date, 'revenue_minor' => $revenue, 'tax_minor' => $tax];
            })
            ->values();
    }

    /** @return array<string, int> account code/name => debited amount */
    public function paymentMix(Carbon $from, Carbon $to): array
    {
        return $this->linesBetween($from, $to)
            ->where('ledger_accounts.type', 'asset')
            ->whereIn('ledger_accounts.code', ['1000', '1010', '1020', '1030'])
            ->get(['ledger_accounts.name', 'journal_lines.debit_minor', 'journal_lines.credit_minor'])
            ->groupBy('name')
            ->map(fn ($rows) => (int) $rows->sum('debit_minor') - (int) $rows->sum('credit_minor'))
            ->all();
    }

    public function taxCollectedMinor(Carbon $from, Carbon $to): int
    {
        return (int) $this->linesBetween($from, $to)
            ->where('ledger_accounts.type', 'tax')
            ->sum('journal_lines.credit_minor');
    }

    /** @return array{current: int, overdue_30: int, overdue_60_plus: int, total: int} */
    public function apAging(?Carbon $asOf = null): array
    {
        $asOf ??= now();
        $open = SupplierInvoice::query()->whereIn('status', ['open', 'matched', 'disputed'])->get();

        $buckets = ['current' => 0, 'overdue_30' => 0, 'overdue_60_plus' => 0, 'total' => 0];
        foreach ($open as $invoice) {
            $outstanding = $invoice->outstandingMinor();
            if ($outstanding <= 0) {
                continue;
            }
            $daysOverdue = $invoice->due_date ? Carbon::parse($invoice->due_date)->diffInDays($asOf, false) : 0;

            $bucket = $daysOverdue <= 0 ? 'current' : ($daysOverdue <= 30 ? 'overdue_30' : 'overdue_60_plus');
            $buckets[$bucket] += $outstanding;
            $buckets['total'] += $outstanding;
        }

        return $buckets;
    }

    /** @param iterable<int, array<int|string, mixed>> $rows */
    public function toCsv(array $headers, iterable $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            fputcsv($out, array_values((array) $row));
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    private function linesBetween(Carbon $from, Carbon $to)
    {
        return JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->whereBetween('journal_entries.business_date', [$from->toDateString(), $to->toDateString()]);
    }
}
