<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Restaurant\Models\DiningTable;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Models\Order;
use App\Domain\Restaurant\Models\OrderLine;
use App\Domain\Restaurant\Models\Shift;
use App\Domain\Restaurant\Services\KitchenService;
use App\Domain\Restaurant\Services\OrderService;
use App\Domain\Restaurant\Services\PaymentService;
use App\Domain\Restaurant\Services\QrOrderService;
use App\Domain\Restaurant\Services\ShiftService;
use App\Domain\Tenancy\Models\Outlet;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

/**
 * Restaurant POS (POS-01..08). Every action is feature-gated ('pos' entitlement)
 * and permission-gated on the server; tenant comes from the host, never input.
 */
class PosController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly OrderService $orders,
        private readonly KitchenService $kitchen,
        private readonly PaymentService $payments,
        private readonly ShiftService $shifts,
    ) {}

    public function index(): View
    {
        $this->gate('pos.operate');
        $tenant = $this->context->tenant();

        return view('tenant.pos', [
            'tenant' => $tenant,
            'outlets' => Outlet::query()->orderBy('name')->get(),
            'tables' => DiningTable::query()->orderBy('name')->get(),
            'menu' => MenuItem::query()->with('variants', 'category')->where('is_available', true)->get()->groupBy('menu_category_id'),
            'openOrders' => Order::query()->whereNotIn('status', ['closed', 'void'])->with('activeLines')->latest()->get(),
            'openShift' => Shift::query()->where('status', 'open')->latest()->first(),
        ]);
    }

    public function openOrder(Request $request): RedirectResponse
    {
        $this->gate('pos.operate');

        $data = $request->validate([
            'outlet_id' => ['required', 'integer'],
            'type' => ['required', 'in:dine_in,takeaway,delivery,counter'],
            'dining_table_id' => ['nullable', 'integer'],
            'covers' => ['nullable', 'integer', 'min:1'],
        ]);

        $outlet = Outlet::findOrFail($data['outlet_id']); // tenant-scoped bind
        $shift = Shift::query()->where('outlet_id', $outlet->id)->where('status', 'open')->first();

        $order = $this->orders->open(
            $this->context->tenant(), $outlet->id, $data['type'],
            $data['dining_table_id'] ?? null, $shift?->id, $data['covers'] ?? 1,
        );

        return redirect()->route('pos.index')->with('status', "Order {$order->number} opened.");
    }

    public function addItem(Request $request, Order $order): RedirectResponse
    {
        $this->gate('pos.operate');

        $data = $request->validate([
            'menu_item_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1'],
            'menu_item_variant_id' => ['nullable', 'integer'],
            'modifier_ids' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $item = MenuItem::findOrFail($data['menu_item_id']);
        $this->guard(fn () => $this->orders->addItem(
            $order, $item, $data['quantity'], $data['menu_item_variant_id'] ?? null,
            array_map('intval', $data['modifier_ids'] ?? []), $data['notes'] ?? null,
        ));

        return back()->with('status', 'Item added.');
    }

    public function send(Order $order): RedirectResponse
    {
        $this->gate('pos.operate');
        $ticket = $this->guard(fn () => $this->kitchen->sendToKitchen($order));

        return back()->with('status', "Sent to kitchen (ticket #{$ticket->id}).");
    }

    public function sendCourse(Request $request, Order $order): RedirectResponse
    {
        $this->gate('pos.operate');
        $data = $request->validate(['course' => ['required', 'integer', 'min:1']]);
        $ticket = $this->guard(fn () => $this->kitchen->sendCourse($order, $data['course']));

        return back()->with('status', "Course {$data['course']} sent to kitchen (ticket #{$ticket->id}).");
    }

    public function approveQr(Order $order): RedirectResponse
    {
        $this->gate('pos.operate');
        app(QrOrderService::class)->approve($order);

        return back()->with('status', "Guest order {$order->number} approved.");
    }

    public function hold(Order $order): RedirectResponse
    {
        $this->gate('pos.operate');
        $this->guard(fn () => $this->orders->hold($order));

        return back()->with('status', "Order {$order->number} held.");
    }

    public function resume(Order $order): RedirectResponse
    {
        $this->gate('pos.operate');
        $this->guard(fn () => $this->orders->resume($order));

        return back()->with('status', "Order {$order->number} resumed.");
    }

    public function amendLine(Request $request, Order $order, OrderLine $line): RedirectResponse
    {
        $this->gate('pos.void');
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $ticket = $this->guard(fn () => $this->kitchen->amendSentLine($order, $line, $data['reason']));

        return back()->with('status', "Kitchen amendment routed (ticket #{$ticket->id}).");
    }

    public function discount(Request $request, Order $order): RedirectResponse
    {
        $this->gate('pos.discount');
        $data = $request->validate(['amount_minor' => ['required', 'integer', 'min:0']]);
        $this->guard(fn () => $this->orders->applyDiscount($order, $data['amount_minor']));

        return back()->with('status', 'Discount applied.');
    }

    public function pay(Request $request, Order $order): RedirectResponse
    {
        $this->gate('pos.payment');

        $data = $request->validate([
            'method' => ['required', 'in:cash,card_ref,mobile,bank,room_charge,credit'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $shift = Shift::query()->where('outlet_id', $order->outlet_id)->where('status', 'open')->first();

        $this->guard(fn () => $this->payments->capture(
            $order, $data['method'], $data['amount_minor'],
            $data['idempotency_key'] ?: (string) Str::uuid(), $shift?->id,
        ));

        $order->refresh();
        $msg = $order->isPaid() ? "Order {$order->number} fully paid." : 'Payment recorded; balance remaining.';

        return back()->with('status', $msg);
    }

    public function refund(Request $request, Order $order): RedirectResponse
    {
        $this->gate('pos.refund');
        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $this->guard(fn () => $this->payments->refund($order, $data['amount_minor'], $data['reason']));

        return back()->with('status', 'Refund approved.');
    }

    public function openShift(Request $request): RedirectResponse
    {
        $this->gate('pos.shift.manage');
        $data = $request->validate([
            'outlet_id' => ['required', 'integer'],
            'opening_float_minor' => ['nullable', 'integer', 'min:0'],
        ]);
        Outlet::findOrFail($data['outlet_id']);
        $this->guard(fn () => $this->shifts->open($data['outlet_id'], $data['opening_float_minor'] ?? 0));

        return back()->with('status', 'Shift opened.');
    }

    public function closeShift(Request $request, Shift $shift): RedirectResponse
    {
        $this->gate('pos.shift.manage');
        $data = $request->validate(['counted_cash_minor' => ['required', 'integer', 'min:0']]);
        $closed = $this->guard(fn () => $this->shifts->close($shift, $data['counted_cash_minor']));

        return back()->with('status', "Shift closed. Variance: {$closed->variance_minor}.");
    }

    /** Server-side feature + permission gate (PLT-08, §3). */
    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        $this->quota->requireFeature($tenant, 'pos');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }

    private function guard(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }
    }
}
