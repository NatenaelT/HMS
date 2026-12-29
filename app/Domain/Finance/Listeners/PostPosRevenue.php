<?php

declare(strict_types=1);

namespace App\Domain\Finance\Listeners;

use App\Domain\Commercial\QuotaService;
use App\Domain\Finance\Services\RevenuePostingService;
use App\Domain\Restaurant\Events\OrderPaid;
use App\Domain\Tenancy\Models\Tenant;

/** Posts POS revenue to the subledger on payment, when 'finance' is entitled. */
class PostPosRevenue
{
    public function __construct(
        private readonly RevenuePostingService $revenue,
        private readonly QuotaService $quota,
    ) {}

    public function handle(OrderPaid $event): void
    {
        $tenant = Tenant::query()->find($event->order->tenant_id);
        if ($tenant !== null && $this->quota->isFeatureEnabled($tenant, 'finance')) {
            $this->revenue->postPosOrder($event->order);
        }
    }
}
