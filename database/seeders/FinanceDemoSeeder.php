<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Finance\ChartOfAccounts;
use App\Domain\Finance\Models\LedgerAccount;
use App\Domain\Finance\Services\PeriodService;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Provisions the default chart of accounts and the current reporting period for
 * the hotel tenant (Addis Grand has the 'finance' entitlement). Editable later.
 */
class FinanceDemoSeeder extends Seeder
{
    public function run(): void
    {
        $context = app(TenantContext::class);

        foreach (['addisgrand'] as $slug) {
            $tenant = Tenant::where('slug', $slug)->first();
            if ($tenant === null) {
                continue;
            }

            $context->withTenant($tenant, function () use ($tenant) {
                foreach (ChartOfAccounts::defaults() as $code => $meta) {
                    LedgerAccount::firstOrCreate(
                        ['tenant_id' => $tenant->id, 'code' => $code],
                        ['name' => $meta['name'], 'type' => $meta['type']],
                    );
                }

                app(PeriodService::class)->ensureMonth(now());
            });
        }
    }
}
