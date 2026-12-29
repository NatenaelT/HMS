<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Pms\Services\ReservationService;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * Releases expired reservation holds so the inventory frees up (PMS-05). Runs
 * per active tenant inside its own context; bounded and safe on shared cron.
 */
class ExpireReservationHoldsCommand extends Command
{
    protected $signature = 'betanor:expire-holds';

    protected $description = 'Cancel reservation holds whose expiry has passed and release inventory.';

    public function handle(TenantContext $context, ReservationService $reservations): int
    {
        $released = 0;

        $tenants = $context->withPlatform(fn () => Tenant::query()->where('status', 'active')->get());

        foreach ($tenants as $tenant) {
            $released += $context->withTenant($tenant, fn () => $reservations->expireHolds());
        }

        $this->info("Expired holds released: {$released}.");

        return self::SUCCESS;
    }
}
