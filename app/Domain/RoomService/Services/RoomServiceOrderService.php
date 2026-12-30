<?php

declare(strict_types=1);

namespace App\Domain\RoomService\Services;

use App\Domain\Access\Audit;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\RoomService\Exceptions\RoomServiceException;
use App\Domain\RoomService\Models\RoomServiceItem;
use App\Domain\RoomService\Models\RoomServiceOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Room-service domain service. Runs inside the active tenant context; never
 * accepts a browser-supplied tenant id or total. Line prices are snapshotted
 * (from the menu item when given), and the order total is recomputed
 * server-side. Every mutation is audited.
 */
class RoomServiceOrderService
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $items
     */
    public function createOrder(array $data, array $items = []): RoomServiceOrder
    {
        if (empty($data['room_number'])) {
            throw new RoomServiceException('A room number is required.');
        }

        return DB::transaction(function () use ($data, $items) {
            $order = RoomServiceOrder::create([
                'reference' => $this->nextReference(),
                'room_number' => $data['room_number'],
                'guest_name' => $data['guest_name'] ?? null,
                'status' => 'received',
                'charge_to_folio' => (bool) ($data['charge_to_folio'] ?? true),
                'notes' => $data['notes'] ?? null,
                'received_at' => now(),
            ]);

            foreach ($items as $item) {
                $this->addItem($order, $item, false);
            }
            $this->recalculate($order);

            Audit::record('room_service.order.created', $order->tenant_id, 'room_service_order', (string) $order->id, null, [
                'reference' => $order->reference, 'room' => $order->room_number, 'items' => count($items),
            ]);

            return $order->refresh();
        });
    }

    /** @param array<string, mixed> $item */
    public function addItem(RoomServiceOrder $order, array $item, bool $recalculate = true): RoomServiceItem
    {
        $this->guardMutable($order);

        $qty = max(1, (int) ($item['quantity'] ?? 1));
        $menuItem = null;
        if (! empty($item['menu_item_id'])) {
            $menuItem = MenuItem::query()->find($item['menu_item_id']); // tenant-scoped
            if ($menuItem === null) {
                throw new RoomServiceException('Menu item not found in this tenant.');
            }
        }

        $unit = $menuItem !== null
            ? (int) $menuItem->base_price_minor            // snapshot current menu price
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

    public function transition(RoomServiceOrder $order, string $status): RoomServiceOrder
    {
        if (! $order->canTransitionTo($status)) {
            throw new RoomServiceException("Cannot move room-service order {$order->reference} from {$order->status} to {$status}.");
        }

        $order->status = $status;
        if ($status === 'delivered') {
            $order->delivered_at = now();
        }
        $order->save();

        Audit::record('room_service.order.transitioned', $order->tenant_id, 'room_service_order', (string) $order->id, null, [
            'to' => $status,
        ]);

        return $order;
    }

    public function recalculate(RoomServiceOrder $order): void
    {
        $order->total_minor = (int) $order->items()->sum('line_total_minor');
        $order->save();
    }

    private function guardMutable(RoomServiceOrder $order): void
    {
        if (in_array($order->status, RoomServiceOrder::TERMINAL_STATES, true)) {
            throw new RoomServiceException("Room-service order {$order->reference} is {$order->status} and cannot be changed.");
        }
    }

    private function nextReference(): string
    {
        return DB::transaction(function () {
            $last = RoomServiceOrder::query()->lockForUpdate()->orderByDesc('id')->value('reference');
            $n = ($last !== null && Str::startsWith($last, 'RS-')) ? (int) Str::after($last, 'RS-') : 0;

            return 'RS-'.str_pad((string) ($n + 1), 5, '0', STR_PAD_LEFT);
        });
    }
}
