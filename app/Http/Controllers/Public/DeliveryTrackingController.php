<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Commercial\QuotaService;
use App\Domain\Delivery\Services\DeliveryService;
use App\Support\Tenancy\TenantContext;
use Illuminate\View\View;

/**
 * Public, unauthenticated delivery tracking (spec §38). Tenant resolved from the
 * host; the order is found by an unguessable, scoped tracking token. Only the
 * status timeline is exposed — no rider location, no fuller customer PII.
 */
class DeliveryTrackingController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly QuotaService $quota,
        private readonly DeliveryService $delivery,
    ) {}

    public function show(string $token): View
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null || ! $this->quota->isFeatureEnabled($tenant, 'food_delivery'), 404);

        $order = $this->delivery->trackingByToken($token);
        abort_if($order === null, 404);

        return view('public.delivery-tracking', [
            'tenant' => $tenant,
            'order' => $order,
            'events' => $order->trackingEvents,
        ]);
    }
}
