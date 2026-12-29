<?php

declare(strict_types=1);

namespace App\Domain\Finance\Listeners;

use App\Domain\Commercial\QuotaService;
use App\Domain\Finance\Services\RevenuePostingService;
use App\Domain\Pms\Events\ReservationCheckedOut;
use App\Domain\Tenancy\Models\Tenant;

/** Posts hotel folio revenue to the subledger at check-out, when entitled. */
class PostFolioRevenue
{
    public function __construct(
        private readonly RevenuePostingService $revenue,
        private readonly QuotaService $quota,
    ) {}

    public function handle(ReservationCheckedOut $event): void
    {
        $tenant = Tenant::query()->find($event->folio->tenant_id);
        if ($tenant !== null && $this->quota->isFeatureEnabled($tenant, 'finance')) {
            $this->revenue->postFolioCheckout($event->folio);
        }
    }
}
