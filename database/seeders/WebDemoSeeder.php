<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Assigns a stable QR menu token to each outlet that has a menu, so the public
 * digital menu (/m/{token}) is reachable in the demo (WEB-03). Tenant-scoped.
 */
class WebDemoSeeder extends Seeder
{
    public function run(): void
    {
        $context = app(TenantContext::class);

        foreach (Tenant::all() as $tenant) {
            $context->withTenant($tenant, function () use ($tenant) {
                $outletIds = MenuCategory::query()->whereNotNull('outlet_id')->pluck('outlet_id')->unique();

                foreach ($outletIds as $outletId) {
                    $outlet = Outlet::query()->find($outletId);
                    if ($outlet !== null && empty($outlet->menu_token)) {
                        $outlet->update(['menu_token' => Str::lower($tenant->slug).'-'.Str::random(16)]);
                    }
                }
            });
        }
    }
}
