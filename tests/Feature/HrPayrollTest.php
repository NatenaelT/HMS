<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Finance\Models\JournalLine;
use App\Domain\Hr\Exceptions\HrException;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\PaySlip;
use App\Domain\Hr\Services\HrService;
use App\Domain\Hr\Services\PayeSchedule;
use App\Domain\Hr\Services\PayrollService;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 10 / CRM-05/06 — staff scheduling rejects overlapping shifts; payroll
 * applies the Ethiopian PAYE schedule and pension, is idempotent per period, and
 * (with finance) posts a balanced wages journal with liabilities, not revenue.
 */
class HrPayrollTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    public function test_paye_schedule_matches_published_brackets(): void
    {
        $paye = new PayeSchedule;

        $this->assertSame(0, $paye->taxFor(50000));       // 500 Birr -> free band
        $this->assertSame(4000, $paye->taxFor(100000));   // 1000 -> 10% - 60 = 40 Birr
        $this->assertSame(15750, $paye->taxFor(200000));  // 2000 -> 15% - 142.50 = 157.50 Birr
        $this->assertSame(375000, $paye->taxFor(1500000)); // 15000 -> 35% - 1500 = 3750 Birr
    }

    public function test_scheduling_rejects_overlapping_shift(): void
    {
        $tenant = $this->makeTenant('hr_a');

        $this->withinTenant($tenant, function () use ($tenant) {
            $hr = app(HrService::class);
            $emp = $hr->hire('Meron', ['tenant_id' => $tenant->id]);

            $hr->scheduleShift($emp, Carbon::parse('2027-01-05 08:00'), Carbon::parse('2027-01-05 16:00'));

            $this->expectException(HrException::class);
            $hr->scheduleShift($emp, Carbon::parse('2027-01-05 15:00'), Carbon::parse('2027-01-05 20:00'));
        });
    }

    public function test_payroll_computes_pension_and_net_and_is_idempotent(): void
    {
        $tenant = $this->makeTenant('hr_b');

        $this->withinTenant($tenant, function () use ($tenant) {
            $hr = app(HrService::class);
            $hr->hire('Salaried', ['tenant_id' => $tenant->id, 'pay_basis' => Employee::BASIS_MONTHLY, 'base_rate_minor' => 200000]);

            $payroll = app(PayrollService::class);
            $start = Carbon::parse('2027-01-01');
            $end = Carbon::parse('2027-01-31');

            $payroll->run('2027-01', $start, $end, 'run:2027-01');
            $payroll->run('2027-01', $start, $end, 'run:2027-01'); // replay

            $this->assertSame(1, PaySlip::query()->count());
            $slip = PaySlip::query()->firstOrFail();

            // 2000 Birr: PAYE 157.50, pension ee 7% = 140, net = 2000 - 157.50 - 140 = 1702.50
            $this->assertSame(15750, $slip->income_tax_minor);
            $this->assertSame(14000, $slip->pension_employee_minor);
            $this->assertSame(22000, $slip->pension_employer_minor);
            $this->assertSame(170250, $slip->net_minor);
        });
    }

    public function test_payroll_posts_balanced_entry_to_liabilities(): void
    {
        $tenant = $this->makeTenant('hr_c');
        $version = Plan::where('key', 'hotel_pro')->first()->versions()->where('version', 1)->first();

        $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);

            app(HrService::class)->hire('Salaried', ['tenant_id' => $tenant->id, 'base_rate_minor' => 200000]);
            app(PayrollService::class)->run('2027-01', Carbon::parse('2027-01-01'), Carbon::parse('2027-01-31'), 'run:x');

            $entry = JournalEntry::query()->where('source_type', 'payroll')->firstOrFail();
            $lines = JournalLine::query()->where('journal_entry_id', $entry->id)->get();

            $this->assertSame((int) $lines->sum('debit_minor'), (int) $lines->sum('credit_minor'));
            $this->assertGreaterThan(0, (int) $lines->sum('debit_minor'));

            $creditAccounts = $lines->where('credit_minor', '>', 0)->map(fn ($l) => $l->account->code)->all();
            $this->assertContains('2300', $creditAccounts); // net wages payable
            $this->assertContains('2310', $creditAccounts); // pension payable
            $this->assertContains('2110', $creditAccounts); // PAYE payable
        });
    }
}
