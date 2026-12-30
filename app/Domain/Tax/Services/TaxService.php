<?php

declare(strict_types=1);

namespace App\Domain\Tax\Services;

use App\Domain\Access\Audit;
use App\Domain\Finance\Models\AccountingPeriod;
use App\Domain\Finance\Models\JournalLine;
use App\Domain\Finance\Models\LedgerAccount;
use App\Domain\Tax\Exceptions\TaxException;
use App\Domain\Tax\Models\TaxFiling;
use App\Domain\Tax\Models\TaxRate;
use Illuminate\Support\Carbon;

/**
 * Tax & fiscal domain service. Runs inside the active tenant context; every
 * mutation is audited. Returns are reconcilable against the GL tax-payable
 * account so filed figures can be checked against the books.
 */
class TaxService
{
    /** Default chart code for output tax payable. */
    private const TAX_PAYABLE_CODE = '2100';

    /** @param array<string, mixed> $data */
    public function addRate(array $data): TaxRate
    {
        $bps = (int) ($data['rate_bps'] ?? 0);
        if ($bps < 0 || $bps > 100000) {
            throw new TaxException('Rate must be between 0 and 1000%.');
        }
        $kind = $data['kind'] ?? 'vat';
        if (! in_array($kind, TaxRate::KINDS, true)) {
            throw new TaxException('Invalid tax kind.');
        }

        $rate = TaxRate::updateOrCreate(
            ['code' => $data['code']],
            ['name' => $data['name'], 'kind' => $kind, 'rate_bps' => $bps, 'active' => (bool) ($data['active'] ?? true)],
        );

        Audit::record('tax.rate.set', $rate->tenant_id, 'tax_rate', (string) $rate->id, null, [
            'code' => $rate->code, 'rate_bps' => $bps,
        ]);

        return $rate;
    }

    /** Net tax payable recognised in the GL for the period (credit − debit on 2100). */
    public function ledgerTaxPayableMinor(AccountingPeriod $period): int
    {
        $account = LedgerAccount::query()->where('code', self::TAX_PAYABLE_CODE)->first();
        if ($account === null) {
            return 0;
        }

        $agg = JournalLine::query()
            ->where('ledger_account_id', $account->id)
            ->whereIn('journal_entry_id', function ($q) use ($period) {
                $q->select('id')->from('journal_entries')
                    ->whereColumn('journal_entries.tenant_id', 'journal_lines.tenant_id')
                    ->whereBetween('business_date', [$period->start_date->toDateString(), $period->end_date->toDateString()]);
            })
            ->selectRaw('COALESCE(SUM(debit_minor),0) AS d, COALESCE(SUM(credit_minor),0) AS c')
            ->first();

        return (int) ($agg->c ?? 0) - (int) ($agg->d ?? 0);
    }

    public function createFiling(AccountingPeriod $period, string $kind, int $taxableBaseMinor, int $taxDueMinor, ?string $reference = null): TaxFiling
    {
        if (! in_array($kind, TaxRate::KINDS, true)) {
            throw new TaxException('Invalid tax kind.');
        }
        if ($taxableBaseMinor < 0 || $taxDueMinor < 0) {
            throw new TaxException('Taxable base and tax due cannot be negative.');
        }

        $filing = TaxFiling::create([
            'accounting_period_id' => $period->id,
            'kind' => $kind,
            'taxable_base_minor' => $taxableBaseMinor,
            'tax_due_minor' => $taxDueMinor,
            'status' => 'draft',
            'reference' => $reference,
        ]);

        Audit::record('tax.filing.created', $filing->tenant_id, 'tax_filing', (string) $filing->id, null, [
            'kind' => $kind, 'tax_due_minor' => $taxDueMinor, 'period' => $period->label,
        ]);

        return $filing;
    }

    public function markFiled(TaxFiling $filing, ?string $filedOn = null): TaxFiling
    {
        if ($filing->status !== 'draft') {
            throw new TaxException('Only a draft return can be filed.');
        }
        $filing->update(['status' => 'filed', 'filed_on' => Carbon::parse($filedOn ?? now())->toDateString()]);
        Audit::record('tax.filing.filed', $filing->tenant_id, 'tax_filing', (string) $filing->id, null, []);

        return $filing;
    }

    public function markPaid(TaxFiling $filing, ?string $paidOn = null): TaxFiling
    {
        if ($filing->status !== 'filed') {
            throw new TaxException('Only a filed return can be marked paid.');
        }
        $filing->update(['status' => 'paid', 'paid_on' => Carbon::parse($paidOn ?? now())->toDateString()]);
        Audit::record('tax.filing.paid', $filing->tenant_id, 'tax_filing', (string) $filing->id, null, []);

        return $filing;
    }
}
