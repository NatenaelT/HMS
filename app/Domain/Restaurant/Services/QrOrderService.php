<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Services;

use App\Domain\Restaurant\Models\DiningTable;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Models\Order;
use App\Domain\Restaurant\Models\QrOrderSubmission;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * QR table ordering (spec §31). A guest who scans a table's QR submits a cart of
 * menu items; the server prices every line from the menu (never from the client,
 * blocking price manipulation) and validates modifiers against the item's groups.
 * Guest orders are flagged `requires_approval` so a waiter must approve before
 * they fire to the kitchen. Submissions are idempotent on a per-tenant key so a
 * double-tap cannot duplicate the order.
 */
final class QrOrderService
{
    public function __construct(private readonly OrderService $orders) {}

    /**
     * @param  array<int,array{menu_item_id:int,quantity:int,variant_id?:int,modifier_ids?:array<int,int>,notes?:string}>  $cart
     */
    public function submit(Tenant $tenant, DiningTable $table, array $cart, string $submissionKey): Order
    {
        if ($cart === []) {
            throw new RuntimeException('Your order is empty.');
        }

        return DB::transaction(function () use ($tenant, $table, $cart, $submissionKey) {
            // Idempotency: a repeat submission key returns the same order untouched.
            $seen = QrOrderSubmission::query()->where('submission_key', $submissionKey)->first();
            if ($seen !== null) {
                return Order::query()->findOrFail($seen->order_id);
            }

            $order = $this->openOrderFor($tenant, $table);

            foreach ($cart as $line) {
                $item = MenuItem::query()->findOrFail((int) $line['menu_item_id']);
                $modifierIds = array_map('intval', $line['modifier_ids'] ?? []);

                // Untrusted client: an item that offers no modifier groups may not
                // carry any modifiers (OrderService's legacy flat path would accept
                // them). Items with groups are validated inside addItem (§31).
                if ($modifierIds !== [] && $item->modifierGroups()->count() === 0) {
                    throw new RuntimeException("Item '{$item->name}' does not offer add-ons.");
                }

                $this->orders->addItem(
                    $order,
                    $item,
                    max(1, (int) ($line['quantity'] ?? 1)),
                    isset($line['variant_id']) ? (int) $line['variant_id'] : null,
                    array_map('intval', $line['modifier_ids'] ?? []),
                    isset($line['notes']) ? (string) $line['notes'] : null,
                );
            }

            QrOrderSubmission::create(['order_id' => $order->id, 'submission_key' => $submissionKey]);

            $table->update(['status' => 'order_placed']);
            $this->orders->event($order, 'qr_submitted', ['table_id' => $table->id]);

            return $order->refresh();
        });
    }

    /** Waiter approval (spec §31): clears the approval hold so the order can be sent to the kitchen. */
    public function approve(Order $order): Order
    {
        if (! $order->requires_approval) {
            return $order;
        }
        $order->update(['requires_approval' => false]);
        $this->orders->event($order, 'qr_approved');

        return $order->refresh();
    }

    public function requestWaiter(DiningTable $table): void
    {
        $order = $this->currentOrder($table);
        if ($order !== null) {
            $this->orders->event($order, 'waiter_requested', ['table_id' => $table->id]);
        }
    }

    public function requestBill(DiningTable $table): void
    {
        $order = $this->currentOrder($table);
        if ($order !== null) {
            $this->orders->event($order, 'bill_requested', ['table_id' => $table->id]);
            $table->update(['status' => 'bill_requested']);
        }
    }

    public function currentOrder(DiningTable $table): ?Order
    {
        return Order::query()
            ->where('dining_table_id', $table->id)
            ->where('type', 'qr_table')
            ->whereNotIn('status', ['closed', 'void'])
            ->latest('id')
            ->first();
    }

    private function openOrderFor(Tenant $tenant, DiningTable $table): Order
    {
        $existing = $this->currentOrder($table);
        if ($existing !== null && ! $existing->isPaid()) {
            return $existing;
        }

        $order = $this->orders->open($tenant, (int) $table->outlet_id, 'qr_table', $table->id);
        $order->update(['requires_approval' => true]);

        return $order->refresh();
    }
}
