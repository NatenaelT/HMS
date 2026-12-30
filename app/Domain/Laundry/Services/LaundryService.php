<?php

declare(strict_types=1);

namespace App\Domain\Laundry\Services;

use App\Domain\Access\Audit;
use App\Domain\Laundry\Exceptions\LaundryException;
use App\Domain\Laundry\Models\LaundryOrder;
use App\Domain\Laundry\Models\LaundryOrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Laundry/valet domain service. Runs inside the active tenant context; never
 * accepts a browser-supplied tenant id. Totals are recomputed server-side from
 * line items (customers cannot set an order total). Every mutation is audited.
 */
class LaundryService
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $items
     */
    public function createOrder(array $data, array $items = []): LaundryOrder
    {
        return DB::transaction(function () use ($data, $items) {
            $order = LaundryOrder::create([
                'reference' => $this->nextReference(),
                'type' => $data['type'] ?? 'guest',
                'customer_name' => $data['customer_name'] ?? null,
                'location' => $data['location'] ?? null,
                'status' => 'received',
                'express' => (bool) ($data['express'] ?? false),
                'charge_to_folio' => (bool) ($data['charge_to_folio'] ?? false),
                'notes' => $data['notes'] ?? null,
                'received_at' => now(),
                'promised_at' => $data['promised_at'] ?? null,
            ]);

            foreach ($items as $item) {
                $this->addItem($order, $item, false);
            }
            $this->recalculate($order);

            Audit::record('laundry.order.created', $order->tenant_id, 'laundry_order', (string) $order->id, null, [
                'reference' => $order->reference,
                'items' => count($items),
            ]);

            return $order->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function addItem(LaundryOrder $order, array $item, bool $recalculate = true): LaundryOrderItem
    {
        $this->guardMutable($order);

        $qty = max(1, (int) ($item['quantity'] ?? 1));
        $unit = max(0, (int) ($item['unit_price_minor'] ?? 0));

        $line = $order->items()->create([
            'description' => $item['description'],
            'service' => $item['service'] ?? 'wash',
            'quantity' => $qty,
            'unit_price_minor' => $unit,
            'line_total_minor' => $qty * $unit,
        ]);

        if ($recalculate) {
            $this->recalculate($order);
        }

        return $line;
    }

    /** Move an order to a new status, enforcing the lifecycle. */
    public function transition(LaundryOrder $order, string $status): LaundryOrder
    {
        if (! $order->canTransitionTo($status)) {
            throw new LaundryException(
                "Cannot move laundry order {$order->reference} from {$order->status} to {$status}."
            );
        }

        $from = $order->status;
        $order->status = $status;
        if ($status === 'delivered') {
            $order->delivered_at = now();
        }
        $order->save();

        Audit::record('laundry.order.transitioned', $order->tenant_id, 'laundry_order', (string) $order->id, null, [
            'from' => $from,
            'to' => $status,
        ]);

        return $order;
    }

    /** Recompute the order total from its line items (server-authoritative). */
    public function recalculate(LaundryOrder $order): void
    {
        $total = (int) $order->items()->sum('line_total_minor');
        $order->total_minor = $total;
        $order->save();
    }

    private function guardMutable(LaundryOrder $order): void
    {
        if (in_array($order->status, LaundryOrder::TERMINAL_STATES, true)) {
            throw new LaundryException("Laundry order {$order->reference} is {$order->status} and cannot be changed.");
        }
    }

    private function nextReference(): string
    {
        return DB::transaction(function () {
            $last = LaundryOrder::query()->lockForUpdate()->orderByDesc('id')->value('reference');
            $n = ($last !== null && Str::startsWith($last, 'LD-')) ? (int) Str::after($last, 'LD-') : 0;

            return 'LD-'.str_pad((string) ($n + 1), 5, '0', STR_PAD_LEFT);
        });
    }
}
