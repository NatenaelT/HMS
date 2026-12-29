<?php

declare(strict_types=1);

namespace App\Domain\Hr\Services;

use App\Domain\Commercial\QuotaService;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\PayRun;
use App\Domain\Hr\Models\PaySlip;
use App\Domain\Hr\Models\WorkShift;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Payroll run (CRM-06). Computes gross pay (monthly salary or hours worked ×
 * hourly rate), Ethiopian PAYE income tax, pension (employee 7% + employer 11%)
 * and net pay per active employee, writing one pay slip each. The run is
 * idempotent per (tenant, source_key). With the finance entitlement it posts the
 * aggregate wages expense and the matching tax / pension / net-payable
 * liabilities to the subledger as one balanced journal entry.
 */
class PayrollService
{
    /** Statutory pension contribution rates (basis points of gross). */
    private const PENSION_EMPLOYEE_BPS = 700;  // 7%

    private const PENSION_EMPLOYER_BPS = 1100; // 11%

    public function __construct(
        private readonly TenantContext $context,
        private readonly QuotaService $quota,
        private readonly PayeSchedule $paye,
        private readonly LedgerService $ledger,
    ) {}

    public function run(string $periodLabel, Carbon $start, Carbon $end, string $sourceKey): PayRun
    {
        $existing = PayRun::query()->where('source_key', $sourceKey)->first();
        if ($existing !== null) {
            return $existing; // idempotent replay
        }

        return DB::transaction(function () use ($periodLabel, $start, $end, $sourceKey) {
            $run = PayRun::create([
                'tenant_id' => $this->context->id(),
                'period_label' => $periodLabel,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'status' => 'draft',
                'source_key' => $sourceKey,
            ]);

            $totals = ['gross' => 0, 'tax' => 0, 'pension_ee' => 0, 'pension_er' => 0, 'net' => 0];

            Employee::query()->where('status', 'active')->get()->each(function (Employee $employee) use ($run, $start, $end, &$totals) {
                $gross = $this->grossFor($employee, $start, $end);
                $tax = $this->paye->taxFor($gross);
                $pensionEe = $this->pct($gross, self::PENSION_EMPLOYEE_BPS);
                $pensionEr = $this->pct($gross, self::PENSION_EMPLOYER_BPS);
                $net = $gross - $tax - $pensionEe;

                PaySlip::create([
                    'tenant_id' => $run->tenant_id,
                    'pay_run_id' => $run->id,
                    'employee_id' => $employee->id,
                    'gross_minor' => $gross,
                    'income_tax_minor' => $tax,
                    'pension_employee_minor' => $pensionEe,
                    'pension_employer_minor' => $pensionEr,
                    'other_deductions_minor' => 0,
                    'net_minor' => $net,
                ]);

                $totals['gross'] += $gross;
                $totals['tax'] += $tax;
                $totals['pension_ee'] += $pensionEe;
                $totals['pension_er'] += $pensionEr;
                $totals['net'] += $net;
            });

            $this->postToLedger($run, $totals);

            return $run->refresh();
        });
    }

    private function grossFor(Employee $employee, Carbon $start, Carbon $end): int
    {
        if ($employee->pay_basis === Employee::BASIS_MONTHLY) {
            return (int) $employee->base_rate_minor;
        }

        // Hourly: sum worked/published shift hours within the period.
        $hours = WorkShift::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', ['published', 'worked'])
            ->where('starts_at', '>=', $start)
            ->where('ends_at', '<=', $end)
            ->get()
            ->sum(fn (WorkShift $s) => $s->hours());

        return (int) round($hours * $employee->base_rate_minor);
    }

    private function pct(int $amountMinor, int $bps): int
    {
        return intdiv($amountMinor * $bps + 5000, 10000); // half-up
    }

    /**
     * @param  array{gross:int, tax:int, pension_ee:int, pension_er:int, net:int}  $t
     */
    private function postToLedger(PayRun $run, array $t): void
    {
        if ($t['gross'] <= 0) {
            return;
        }
        if (! $this->quota->isFeatureEnabled($this->context->tenant(), 'finance')) {
            return;
        }

        // Dr wages expense + employer pension expense; Cr PAYE, pension and net payable.
        $lines = [
            ['account' => '5100', 'debit' => $t['gross']],
            ['account' => '5110', 'debit' => $t['pension_er']],
            ['account' => '2110', 'credit' => $t['tax']],
            ['account' => '2310', 'credit' => $t['pension_ee'] + $t['pension_er']],
            ['account' => '2300', 'credit' => $t['net']],
        ];

        $this->ledger->post(
            'payroll',
            $run->id,
            'Payroll '.$run->period_label,
            $run->period_end instanceof Carbon ? $run->period_end : Carbon::parse($run->period_end),
            'payroll:'.$run->source_key,
            array_values(array_filter($lines, fn ($l) => ($l['debit'] ?? 0) > 0 || ($l['credit'] ?? 0) > 0)),
        );
    }
}
