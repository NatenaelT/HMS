<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Services;

use App\Domain\Restaurant\Exceptions\TableException;
use App\Domain\Restaurant\Models\DiningArea;
use App\Domain\Restaurant\Models\DiningTable;
use App\Domain\Restaurant\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Restaurant floor & table management (spec §4). Operates within the active
 * tenant context; every table and area is tenant-scoped by `BelongsToTenant`.
 *
 * Table operations (seat / transfer / combine) keep the table status lifecycle
 * and open orders consistent, and are guarded so a party is never silently
 * moved onto a table in another outlet, and an occupied table is never
 * double-seated.
 */
final class TableService
{
    public function __construct(private readonly OrderService $orders) {}

    public function defineArea(int $outletId, string $name, string $type = 'dining_hall', int $displayOrder = 0): DiningArea
    {
        if (! in_array($type, DiningArea::TYPES, true)) {
            throw new TableException("Unknown dining area type '{$type}'.");
        }

        return DiningArea::create([
            'outlet_id' => $outletId,
            'name' => $name,
            'type' => $type,
            'display_order' => $displayOrder,
            'is_active' => true,
        ]);
    }

    /**
     * Register a table. A unique QR token is minted so the table can be used for
     * QR table ordering (spec §30/§31). The token is tenant-unique, not guessable.
     *
     * @param  array{code?:string,section?:string,seats?:int,dining_area_id?:int,reservable?:bool,assigned_waiter_id?:int}  $attrs
     */
    public function createTable(int $outletId, string $name, array $attrs = []): DiningTable
    {
        return DiningTable::create([
            'outlet_id' => $outletId,
            'dining_area_id' => $attrs['dining_area_id'] ?? null,
            'name' => $name,
            'code' => $attrs['code'] ?? null,
            'section' => $attrs['section'] ?? null,
            'seats' => $attrs['seats'] ?? 2,
            'assigned_waiter_id' => $attrs['assigned_waiter_id'] ?? null,
            'status' => 'available',
            'qr_token' => $this->mintToken(),
            'reservable' => $attrs['reservable'] ?? true,
            'is_active' => true,
        ]);
    }

    public function assignWaiter(DiningTable $table, ?int $userId): DiningTable
    {
        $table->update(['assigned_waiter_id' => $userId]);

        return $table->refresh();
    }

    /** Transition a table's status, validating against the allowed lifecycle. */
    public function setStatus(DiningTable $table, string $status): DiningTable
    {
        if (! in_array($status, DiningTable::STATUSES, true)) {
            throw new TableException("Invalid table status '{$status}'.");
        }

        if ($status === 'available' && $table->openOrders()->exists()) {
            throw new TableException('Cannot free a table that still has an open order.');
        }

        $table->update(['status' => $status]);

        return $table->refresh();
    }

    public function activate(DiningTable $table): DiningTable
    {
        $table->update(['is_active' => true]);

        return $table->refresh();
    }

    public function deactivate(DiningTable $table): DiningTable
    {
        if ($table->openOrders()->exists()) {
            throw new TableException('Cannot deactivate a table with an open order.');
        }

        $table->update(['is_active' => false, 'status' => 'unavailable']);

        return $table->refresh();
    }

    public function rotateQr(DiningTable $table): DiningTable
    {
        $table->update(['qr_token' => $this->mintToken()]);

        return $table->refresh();
    }

    /**
     * Move an open order to another table (spec §12 "transfer orders"). Both
     * tables must belong to the same tenant and outlet. The destination table is
     * marked occupied; the source table is sent to cleaning once it has no other
     * open orders.
     */
    public function transferOrder(Order $order, DiningTable $to): void
    {
        if ($order->isPaid() || $order->status === 'void') {
            throw new TableException('A settled or voided order cannot be transferred.');
        }

        if (! $to->is_active) {
            throw new TableException('Cannot transfer onto an inactive table.');
        }

        if ((int) $to->outlet_id !== (int) $order->outlet_id) {
            throw new TableException('Cannot transfer an order to a table in another outlet.');
        }

        DB::transaction(function () use ($order, $to) {
            $from = $order->dining_table_id
                ? DiningTable::query()->find($order->dining_table_id)
                : null;

            $order->update(['dining_table_id' => $to->id]);
            $to->update(['status' => 'occupied']);

            if ($from && ! $from->openOrders()->exists()) {
                $from->update(['status' => 'cleaning']);
            }

            $this->orders->event($order, 'table_transferred', [
                'from_table_id' => $from?->id,
                'to_table_id' => $to->id,
            ]);
        });
    }

    /**
     * Combine two tables (spec §4): every open order on `$from` moves to `$into`,
     * then `$from` is freed. Returns the number of orders moved.
     */
    public function combineTables(DiningTable $from, DiningTable $into): int
    {
        if ((int) $from->outlet_id !== (int) $into->outlet_id) {
            throw new TableException('Cannot combine tables across outlets.');
        }

        if ($from->is($into)) {
            throw new TableException('Cannot combine a table with itself.');
        }

        return DB::transaction(function () use ($from, $into) {
            $orders = $from->openOrders()->get();
            foreach ($orders as $order) {
                $this->transferOrder($order, $into);
            }

            $from->refresh();
            if (! $from->openOrders()->exists()) {
                $from->update(['status' => 'cleaning']);
            }

            return $orders->count();
        });
    }

    private function mintToken(): string
    {
        return Str::lower(Str::random(40));
    }
}
