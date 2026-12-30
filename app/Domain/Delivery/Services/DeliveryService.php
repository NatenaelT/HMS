<?php

declare(strict_types=1);

namespace App\Domain\Delivery\Services;

use App\Domain\Access\Audit;
use App\Domain\Delivery\Exceptions\DeliveryException;
use App\Domain\Delivery\Models\DeliveryOrder;
use App\Domain\Delivery\Models\DeliveryOrderItem;
use App\Domain\Restaurant\Models\MenuItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Food-delivery domain service. Runs inside the active tenant context; never
 * accepts a browser-supplied tenant id or total. Line prices are snapshotted
 * and the order total is recomputed server-side. Every mutation is audited.
 */
class DeliveryService
{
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

        Audit::record('delivery.order.transitioned', $order->tenant_id, 'delivery_order', (string) $order->id, null, ['to' => $status]);

        return $order;
    }

    public function recalculate(DeliveryOrder $order): void
    {
        $order->total_minor = (int) $order->items()->sum('line_total_minor');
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
