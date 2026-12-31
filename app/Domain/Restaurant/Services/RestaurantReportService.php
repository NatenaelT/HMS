<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Services;

use App\Domain\Delivery\Models\DeliveryOrder;
use App\Domain\Restaurant\Models\Order;
use App\Domain\Restaurant\Models\OrderLine;
use App\Domain\Restaurant\Models\Payment;
use App\Domain\Restaurant\Models\Refund;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Restaurant operational reports (spec §52/§53) sourced directly from order data
 * (not the GL), so they reconcile with POS sales. "Sales" means orders settled
 * (paid/closed) with paid_at in the window. All amounts are integer minor units.
 * Every query is tenant-scoped by BelongsToTenant — reports never cross tenants.
 */
final class RestaurantReportService
{
    /** @return array{orders:int,gross_minor:int,discount_minor:int,tax_minor:int,net_minor:int,total_minor:int,avg_order_minor:int} */
    public function salesSummary(CarbonInterface $from, CarbonInterface $to): array
    {
        $orders = $this->paidOrders($from, $to)->get();
        $count = $orders->count();
        $gross = (int) $orders->sum('subtotal_minor');
        $discount = (int) $orders->sum('discount_minor');
        $tax = (int) $orders->sum('tax_minor');
        $total = (int) $orders->sum('total_minor');

        return [
            'orders' => $count,
            'gross_minor' => $gross,
            'discount_minor' => $discount,
            'tax_minor' => $tax,
            'net_minor' => $gross - $discount,
            'total_minor' => $total,
            'avg_order_minor' => $count > 0 ? intdiv($total, $count) : 0,
        ];
    }

    /** @return array<int,array{menu_item_id:?int,name:string,quantity:int,revenue_minor:int}> */
    public function salesByProduct(CarbonInterface $from, CarbonInterface $to): array
    {
        $orderIds = $this->paidOrders($from, $to)->pluck('id');

        return OrderLine::query()
            ->whereIn('order_id', $orderIds)
            ->where('status', '!=', 'void')
            ->selectRaw('menu_item_id, name, SUM(quantity) as qty, SUM(line_total_minor) as revenue')
            ->groupBy('menu_item_id', 'name')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($r) => [
                'menu_item_id' => $r->menu_item_id !== null ? (int) $r->menu_item_id : null,
                'name' => (string) $r->name,
                'quantity' => (int) $r->qty,
                'revenue_minor' => (int) $r->revenue,
            ])->all();
    }

    /** @return array<string,int> order type => total settled */
    public function salesByChannel(CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->paidOrders($from, $to)
            ->selectRaw('type, SUM(total_minor) as total')
            ->groupBy('type')
            ->pluck('total', 'type')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /** @return array<string,int> payment method => captured amount */
    public function paymentMix(CarbonInterface $from, CarbonInterface $to): array
    {
        return Payment::query()
            ->where('status', 'captured')
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('method, SUM(amount_minor) as total')
            ->groupBy('method')
            ->pluck('total', 'method')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /** @return array{discount_minor:int,refund_minor:int,refund_count:int} */
    public function discountsAndRefunds(CarbonInterface $from, CarbonInterface $to): array
    {
        $discount = (int) $this->paidOrders($from, $to)->sum('discount_minor');
        $refunds = Refund::query()->whereBetween('created_at', [$from, $to])->get();

        return [
            'discount_minor' => $discount,
            'refund_minor' => (int) $refunds->sum('amount_minor'),
            'refund_count' => $refunds->count(),
        ];
    }

    /** @return array{orders:int,revenue_minor:int,fees_minor:int,cod_collected_minor:int} */
    public function deliverySummary(CarbonInterface $from, CarbonInterface $to): array
    {
        $orders = DeliveryOrder::query()
            ->where('status', 'delivered')
            ->whereBetween('delivered_at', [$from, $to])
            ->get();

        return [
            'orders' => $orders->count(),
            'revenue_minor' => (int) $orders->sum('total_minor'),
            'fees_minor' => (int) $orders->sum('delivery_fee_minor'),
            'cod_collected_minor' => (int) $orders->sum('cod_collected_minor'),
        ];
    }

    /** @return Builder<Order> */
    private function paidOrders(CarbonInterface $from, CarbonInterface $to)
    {
        return Order::query()
            ->whereIn('status', ['paid', 'closed'])
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$from, $to]);
    }
}
