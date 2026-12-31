<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Services;

use App\Domain\Configuration\SettingsResolver;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Models\Modifier;
use App\Domain\Restaurant\Models\Order;
use App\Domain\Restaurant\Models\OrderEvent;
use App\Domain\Restaurant\Models\OrderLine;
use App\Domain\Restaurant\Money;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Restaurant order lifecycle and money math (POS-01..06). Operates within the
 * active tenant context. Totals are recomputed deterministically from snapshots
 * on every change; paid bills are not mutated (corrections go through refunds).
 */
final class OrderService
{
    public function __construct(private readonly SettingsResolver $settings) {}

    public function open(Tenant $tenant, int $outletId, string $type = 'dine_in', ?int $tableId = null, ?int $shiftId = null, int $covers = 1): Order
    {
        $order = Order::create([
            'outlet_id' => $outletId,
            'dining_table_id' => $tableId,
            'shift_id' => $shiftId,
            'number' => 'O-'.$outletId.'-'.now()->format('ymdHis').'-'.Str::upper(Str::random(3)),
            'type' => $type,
            'status' => 'open',
            'covers' => $covers,
            'opened_by' => Auth::id(),
        ]);

        $this->event($order, 'opened', ['type' => $type]);

        return $order;
    }

    /** @param array<int,int> $modifierIds */
    public function addItem(Order $order, MenuItem $item, int $quantity = 1, ?int $variantId = null, array $modifierIds = [], ?string $notes = null, int $course = 1): OrderLine
    {
        $this->assertMutable($order);

        if (! $item->isSellable()) {
            $why = $item->is_sold_out ? 'sold out' : 'unavailable';
            throw new RuntimeException("Menu item '{$item->name}' is {$why}.");
        }

        // Charge the active promotional price when set, else the base price (§7).
        $unit = $item->sellingPriceMinor();
        $name = $item->name;

        if ($variantId !== null) {
            $variant = $item->variants()->findOrFail($variantId);
            $unit += (int) $variant->price_delta_minor;
            $name .= ' ('.$variant->name.')';
        }

        $modifiers = Modifier::query()->whereIn('id', $modifierIds)->get();
        $this->validateModifierSelection($item, $modifiers);
        $modTotal = (int) $modifiers->sum('price_delta_minor');

        return DB::transaction(function () use ($order, $item, $variantId, $quantity, $unit, $modTotal, $name, $notes, $course, $modifiers) {
            $line = OrderLine::create([
                'order_id' => $order->id,
                'menu_item_id' => $item->id,
                'menu_item_variant_id' => $variantId,
                'name' => $name,
                'quantity' => $quantity,
                'unit_price_minor' => $unit,
                'line_total_minor' => ($unit + $modTotal) * $quantity,
                'tax_class' => $item->tax_class,
                'notes' => $notes,
                'course' => $course,
                'status' => 'draft',
            ]);

            foreach ($modifiers as $mod) {
                $line->modifiers()->create([
                    'modifier_id' => $mod->id,
                    'name' => $mod->name,
                    'price_delta_minor' => $mod->price_delta_minor,
                ]);
            }

            $this->recalculate($order);

            return $line;
        });
    }

    public function voidLine(Order $order, OrderLine $line, ?string $reason = null): void
    {
        $this->assertMutable($order);

        // A line already sent to the kitchen is not silently removed — cancelling it
        // must be routed as a recorded amendment ticket (§12, via KitchenService).
        if ($line->status === 'sent') {
            throw new RuntimeException('This item is already sent to the kitchen; cancel it as a kitchen amendment.');
        }

        $line->update(['status' => 'void']);
        $this->recalculate($order);
        $this->event($order, 'line_voided', ['line_id' => $line->id, 'reason' => $reason]);
    }

    /** Park an order (spec §10/§12). A held order cannot be sent until resumed. */
    public function hold(Order $order): Order
    {
        $this->assertMutable($order);
        if ($order->isHeld()) {
            throw new RuntimeException('Order is already on hold.');
        }
        $order->update(['held_at' => now()]);
        $this->event($order, 'held');

        return $order->refresh();
    }

    public function resume(Order $order): Order
    {
        if (! $order->isHeld()) {
            throw new RuntimeException('Order is not on hold.');
        }
        $order->update(['held_at' => null]);
        $this->event($order, 'resumed');

        return $order->refresh();
    }

    public function applyDiscount(Order $order, int $amountMinor): void
    {
        $this->assertMutable($order);

        if ($amountMinor < 0 || $amountMinor > $order->subtotal_minor) {
            throw new RuntimeException('Invalid discount amount.');
        }

        $order->discount_minor = $amountMinor;
        $order->save();
        $this->recalculate($order);
        $this->event($order, 'discount_applied', ['amount_minor' => $amountMinor]);
    }

    /** Recompute subtotal/tax/total from active line snapshots (deterministic). */
    public function recalculate(Order $order): Order
    {
        $subtotal = (int) $order->activeLines()->sum('line_total_minor');
        $discount = min((int) $order->discount_minor, $subtotal);
        $taxable = $subtotal - $discount;

        $rateBps = (int) $this->settings->published(
            Tenant::findOrFail($order->tenant_id),
            'tax.vat_rate_bps',
            1500, // default 15% VAT, configurable via the settings engine
        );

        $tax = Money::taxExclusive($taxable, $rateBps);

        $order->forceFill([
            'subtotal_minor' => $subtotal,
            'discount_minor' => $discount,
            'tax_minor' => $tax,
            'total_minor' => $taxable + $tax,
        ])->save();

        return $order->refresh();
    }

    /**
     * Enforce modifier-group selection rules (spec §8) when the item defines
     * groups: chosen modifiers must belong to one of the item's groups (prevents
     * arbitrary modifier / price injection), and each group's required / min /
     * max selection limits must hold. Items without groups keep legacy flat
     * modifier behaviour.
     *
     * @param  Collection<int,Modifier>  $modifiers
     */
    private function validateModifierSelection(MenuItem $item, $modifiers): void
    {
        $groups = $item->modifierGroups()->get();
        if ($groups->isEmpty()) {
            return;
        }

        $allowed = $groups->pluck('id')->all();

        foreach ($modifiers as $mod) {
            if ($mod->modifier_group_id === null || ! in_array($mod->modifier_group_id, $allowed, true)) {
                throw new RuntimeException("Modifier '{$mod->name}' is not offered for '{$item->name}'.");
            }
        }

        $chosenByGroup = $modifiers->groupBy('modifier_group_id');

        foreach ($groups as $group) {
            $count = $chosenByGroup->get($group->id)?->count() ?? 0;
            $min = $group->is_required ? max(1, (int) $group->min_select) : (int) $group->min_select;

            if ($count < $min) {
                throw new RuntimeException("'{$group->name}' requires at least {$min} selection(s).");
            }
            if ($group->max_select !== null && $count > (int) $group->max_select) {
                throw new RuntimeException("'{$group->name}' allows at most {$group->max_select} selection(s).");
            }
        }
    }

    private function assertMutable(Order $order): void
    {
        if (in_array($order->status, ['paid', 'closed', 'void'], true)) {
            throw new RuntimeException('A paid or closed order cannot be modified; use a refund.');
        }
    }

    public function event(Order $order, string $type, array $data = []): void
    {
        OrderEvent::create([
            'order_id' => $order->id,
            'type' => $type,
            'actor_id' => Auth::id(),
            'data' => $data ?: null,
            'occurred_at' => now(),
        ]);
    }
}
