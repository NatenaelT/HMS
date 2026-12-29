<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Services\PayrollService;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample staff and one payroll run for the hotel tenant (Addis Grand carries the
 * 'hr' entitlement). Payroll posts to finance as wages expense + liabilities.
 */
class HrDemoSeeder extends Seeder
{
    public function run(): void
    {
        $context = app(TenantContext::class);
        $tenant = Tenant::where('slug', 'addisgrand')->first();
        if ($tenant === null) {
            return;
        }

        $context->withTenant($tenant, function () use ($tenant) {
            Employee::firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => 'Abebe Bekele'],
                ['job_title' => 'Front office manager', 'pay_basis' => 'monthly', 'base_rate_minor' => 1800000, 'hired_on' => now()->subYears(2)],
            );
            Employee::firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => 'Hanna Girma'],
                ['job_title' => 'Waiter', 'pay_basis' => 'monthly', 'base_rate_minor' => 450000, 'hired_on' => now()->subMonths(6)],
            );

            $start = Carbon::now()->startOfMonth();
            $end = Carbon::now()->endOfMonth();
            app(PayrollService::class)->run($start->format('Y-m'), $start, $end, 'demo-payroll:'.$start->format('Y-m'));
        });
    }
}
