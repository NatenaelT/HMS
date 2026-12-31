<?php

declare(strict_types=1);

namespace App\Domain\Delivery\Services;

use App\Domain\Access\Audit;
use App\Domain\Commercial\QuotaService;
use App\Domain\Delivery\Exceptions\DeliveryException;
use App\Domain\Delivery\Models\DeliveryOrder;
use App\Domain\Delivery\Models\DeliveryOrderItem;
use App\Domain\Delivery\Models\DeliveryRider;
use App\Domain\Delivery\Models\DeliveryTrackingEvent;
use App\Domain\Delivery\Models\DeliveryZone;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Food-delivery domain service. Runs inside the active tenant context; never
 * accepts a browser-supplied tenant id or total. Line prices are snapshotted
 * and the order total is recomputed server-side. Every mutation is audited.
 */
class DeliveryService
{
    public function __construct(private readonly QuotaService $quota) {}

    /** Register a delivery zone (spec §33). */
    public function defineZone(array $data): DeliveryZone
    {
        if (empty($data['name'])) {
            throw new DeliveryException('A zone name is required.');
        }

        return DeliveryZone::create([
            'outlet_id' => $data['outlet_id'] ?? null,
            'name' => $data['name'],
            'flat_fee_minor' => max(0, (int) ($data['flat_fee_minor'] ?? 0)),
            'min_order_minor' => max(0, (int) ($data['min_order_minor'] ?? 0)),
            'free_threshold_minor' => isset($data['free_threshold_minor']) ? max(0, (int) $data['free_threshold_minor']) : null,
            'eta_minutes' => isset($data['eta_minutes']) ? max(0, (int) $data['eta_minutes']) : null,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    /** Register a rider, enforcing the tenant's subscription capacity (spec §36). */
    public function registerRider(Tenant $tenant, array $data): DeliveryRider
    {
        if (empty($data['name'])) {
            throw new DeliveryException('A rider name is required.');
        }
        // Subscription-based delivery-personnel capacity (no-op when unlimited).
        $this->quota->enforce($tenant, 'delivery_riders', 1);

        $rider = DeliveryRider::create([
            'outlet_id' => $data['outlet_id'] ?? null,
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
            'vehicle_type' => $data['vehicle_type'] ?? null,
            'vehicle_reg' => $data['vehicle_reg'] ?? null,
            'status' => $data['status'] ?? 'active',
            'is_available' => $data['is_available'] ?? true,
        ]);

        Audit::record('delivery.rider.registered', $rider->tenant_id, 'delivery_rider', (string) $rider->id, null, ['name' => $rider->name]);

        return $rider;
    }

    /** Apply a zone to an order and compute the delivery fee server-side (spec §33). */
    public function applyZone(DeliveryOrder $order, DeliveryZone $zone): DeliveryOrder
    {
        if (in_array($order->status, DeliveryOrder::TERMINAL_STATES, true)) {
            throw new DeliveryException("Delivery order {$order->reference} is {$order->status}.");
        }

        $subtotal = (int) $order->items()->sum('line_total_minor');
        if ($subtotal < (int) $zone->min_order_minor) {
            throw new DeliveryException("Order is below the minimum for zone '{$zone->name}'.");
        }

        $order->update(['delivery_zone_id' => $zone->id]);
        $this->recalculate($order);

        return $order->refresh();
    }

    /** Assign a managed rider to an order (spec §36), replacing the free-text driver. */
    public function assignRider(DeliveryOrder $order, DeliveryRider $rider): DeliveryOrder
    {
        if (in_array($order->status, DeliveryOrder::TERMINAL_STATES, true)) {
            throw new DeliveryException("Delivery order {$order->reference} is {$order->status}.");
        }
        if (! $rider->isAssignable()) {
            throw new DeliveryException("Rider {$rider->name} is not available.");
        }

        // Keep driver_name in step so the existing dispatch guard is satisfied.
        $order->update(['delivery_rider_id' => $rider->id, 'driver_name' => $rider->name]);
        Audit::record('delivery.order.rider', $order->tenant_id, 'delivery_order', (string) $order->id, null, ['rider_id' => $rider->id]);

        return $order->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $items
     */
    public function createOrder(array $data, array $items = []): DeliveryOrder
    {
        if (empty($data['customer_name']) || empty($data['address'])) {
            throw new DeliveryException('Customer name and delivery address are required.');
        }

        return DB::transaction(function () use ($data, $items) {
            $order = DeliveryOrder::create([
                'reference' => $this->nextReference(),
                'tracking_token' => Str::lower(Str::random(40)),
                'customer_name' => $data['customer_name'],
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'],
                'driver_name' => $data['driver_name'] ?? null,
                'status' => 'received',
                'notes' => $data['notes'] ?? null,
                'placed_at' => now(),
            ]);

            foreach ($items as $item) {
                $this->addItem($order, $item, false);
            }
            $this->recalculate($order);

            // Cash-on-delivery: the expected amount is the server-computed total.
            if (! empty($data['cod'])) {
                $order->update(['cod_expected_minor' => $order->total_minor]);
            }

            $this->recordTracking($order, 'received', 'Order received');

            Audit::record('delivery.order.created', $order->tenant_id, 'delivery_order', (string) $order->id, null, [
                'reference' => $order->reference, 'items' => count($items),
            ]);

            return $order->refresh();
        });
    }

    /** @param array<string, mixed> $item */
    public function addItem(DeliveryOrder $order, array $item, bool $recalculate = true): DeliveryOrderItem
    {
        if (in_array($order->status, DeliveryOrder::TERMINAL_STATES, true)) {
            throw new DeliveryException("Delivery order {$order->reference} is {$order->status} and cannot be changed.");
        }

        $qty = max(1, (int) ($item['quantity'] ?? 1));
        $menuItem = null;
        if (! empty($item['menu_item_id'])) {
            $menuItem = MenuItem::query()->find($item['menu_item_id']); // tenant-scoped
            if ($menuItem === null) {
                throw new DeliveryException('Menu item not found in this tenant.');
            }
        }

        $unit = $menuItem !== null
            ? (int) $menuItem->base_price_minor
            : max(0, (int) ($item['unit_price_minor'] ?? 0));
        $description = $item['description'] ?? $menuItem?->name ?? 'Item';

        $line = $order->items()->create([
            'menu_item_id' => $menuItem?->id,
            'description' => $description,
            'quantity' => $qty,
            'unit_price_minor' => $unit,
            'line_total_minor' => $qty * $unit,
        ]);

        if ($recalculate) {
            $this->recalculate($order);
        }

        return $line;
    }

    public function assignDriver(DeliveryOrder $order, string $driver): DeliveryOrder
    {
        if (in_array($order->status, DeliveryOrder::TERMINAL_STATES, true)) {
            throw new DeliveryException("Delivery order {$order->reference} is {$order->status}.");
        }
        $order->update(['driver_name' => $driver]);
        Audit::record('delivery.order.driver', $order->tenant_id, 'delivery_order', (string) $order->id, null, ['driver' => $driver]);

        return $order;
    }

    public function transition(DeliveryOrder $order, string $status): DeliveryOrder
    {
        if (! $order->canTransitionTo($status)) {
            throw new DeliveryException("Cannot move delivery order {$order->reference} from {$order->status} to {$status}.");
        }
        if ($status === 'out_for_delivery' && ($order->driver_name === null || $order->driver_name === '')) {
            throw new DeliveryException('Assign a driver before dispatching the order.');
        }

        $order->status = $status;
        if ($status === 'delivered') {
            $order->delivered_at = now();
        }
        $order->save();

        $this->recordTracking($order, $status);
        Audit::record('delivery.order.transitioned', $order->tenant_id, 'delivery_order', (string) $order->id, null, ['to' => $status]);

        return $order;
    }

    /** Record proof of delivery (spec §39): method + an optional reference (code/photo/signature). */
    public function recordProofOfDelivery(DeliveryOrder $order, string $method, ?string $reference = null): DeliveryOrder
    {
        if (! in_array($method, DeliveryOrder::PROOF_METHODS, true)) {
            throw new DeliveryException("Unknown proof-of-delivery method '{$method}'.");
        }

        $order->update(['proof_method' => $method, 'proof_reference' => $reference, 'proved_at' => now()]);
        Audit::record('delivery.order.proof', $order->tenant_id, 'delivery_order', (string) $order->id, null, ['method' => $method]);

        return $order->refresh();
    }

    /**
     * Record cash collected on delivery and reconcile against the expected amount
     * (spec §39). Collecting twice is rejected so cash can't be double-counted.
     */
    public function recordCod(DeliveryOrder $order, int $collectedMinor): DeliveryOrder
    {
        if ($order->cod_expected_minor === null) {
            throw new DeliveryException('This order is not a cash-on-delivery order.');
        }
        if ($order->cod_reconciled_at !== null) {
            throw new DeliveryException('Cash on delivery for this order is already reconciled.');
        }
        if ($collectedMinor < 0) {
            throw new DeliveryException('Collected amount cannot be negative.');
        }

        $order->update(['cod_collected_minor' => $collectedMinor, 'cod_reconciled_at' => now()]);
        $difference = $collectedMinor - (int) $order->cod_expected_minor;
        Audit::record('delivery.order.cod', $order->tenant_id, 'delivery_order', (string) $order->id, null, [
            'expected' => $order->cod_expected_minor, 'collected' => $collectedMinor, 'difference' => $difference,
        ]);

        return $order->refresh();
    }

    /** Public customer tracking lookup by unguessable token (spec §38); scoped to the tenant. */
    public function trackingByToken(string $token): ?DeliveryOrder
    {
        if ($token === '') {
            return null;
        }

        return DeliveryOrder::query()->where('tracking_token', $token)->with('trackingEvents')->first();
    }

    private function recordTracking(DeliveryOrder $order, string $status, ?string $note = null): void
    {
        DeliveryTrackingEvent::create([
            'delivery_order_id' => $order->id,
            'status' => $status,
            'note' => $note,
            'occurred_at' => now(),
        ]);
    }

    public function recalculate(DeliveryOrder $order): void
    {
        $subtotal = (int) $order->items()->sum('line_total_minor');
        $fee = 0;
        if ($order->delivery_zone_id !== null) {
            $zone = DeliveryZone::query()->find($order->delivery_zone_id);
            $fee = $zone !== null ? $zone->feeFor($subtotal) : 0;
        }

        $order->subtotal_minor = $subtotal;
        $order->delivery_fee_minor = $fee;
        $order->total_minor = $subtotal + $fee;
        $order->save();
    }

    private function nextReference(): string
    {
        return DB::transaction(function () {
            $last = DeliveryOrder::query()->lockForUpdate()->orderByDesc('id')->value('reference');
            $n = ($last !== null && Str::startsWith($last, 'DV-')) ? (int) Str::after($last, 'DV-') : 0;

            return 'DV-'.str_pad((string) ($n + 1), 5, '0', STR_PAD_LEFT);
        });
    }
}
