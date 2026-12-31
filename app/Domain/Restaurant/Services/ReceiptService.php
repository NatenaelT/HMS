<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Services;

use App\Domain\Configuration\SettingsResolver;
use App\Domain\Restaurant\Models\DiningTable;
use App\Domain\Restaurant\Models\Order;
use App\Domain\Restaurant\Models\Payment;
use App\Domain\Restaurant\Models\Receipt;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Str;

/**
 * Immutable fiscal receipts (spec §29). The first issue for an order is the
 * original; any later call is a clearly-marked reprint/copy (POS-07). The
 * snapshot captures the full receipt content — business identity, outlet,
 * cashier, waiter, table, line detail, taxes, tenders, a QR payload and footer —
 * and the tenant's configured receipt format (width, language). Format and
 * identity come from the settings engine, so they are changeable without code.
 */
final class ReceiptService
{
    public function __construct(private readonly SettingsResolver $settings) {}

    public function issue(Order $order): Receipt
    {
        $existing = Receipt::query()->where('order_id', $order->id)->whereNull('copy_of')->first();
        if ($existing) {
            return $this->reprint($existing);
        }

        $order->loadMissing('activeLines', 'payments');
        $number = 'R-'.now()->format('ymd').'-'.Str::upper(Str::random(5));

        return Receipt::create([
            'order_id' => $order->id,
            'number' => $number,
            'payload' => $this->snapshot($order, $number),
        ]);
    }

    public function reprint(Receipt $receipt): Receipt
    {
        // Always anchor copies to the original, even if a copy is passed in.
        $original = $receipt->copy_of !== null
            ? Receipt::query()->findOrFail($receipt->copy_of)
            : $receipt;

        return Receipt::create([
            'order_id' => $original->order_id,
            'number' => $original->number.'-C'.(Receipt::where('copy_of', $original->id)->count() + 1),
            'payload' => $original->payload,
            'copy_of' => $original->id,
        ]);
    }

    private function snapshot(Order $order, string $number): array
    {
        $tenant = Tenant::findOrFail($order->tenant_id);
        $outlet = Outlet::query()->find($order->outlet_id);
        $table = $order->dining_table_id ? DiningTable::query()->find($order->dining_table_id) : null;

        // Cashier = whoever captured the settling tender; fall back to who opened it.
        $cashierId = (int) (Payment::query()->where('order_id', $order->id)
            ->where('status', 'captured')->latest('id')->value('created_by') ?? $order->opened_by);

        return [
            'business' => [
                'name' => $tenant->name,
                'tax_id' => $this->settings->published($tenant, 'receipt.tax_id'),
                'address' => $this->settings->published($tenant, 'receipt.address'),
                'phone' => $this->settings->published($tenant, 'receipt.phone'),
            ],
            'outlet' => $outlet?->name,
            'order_number' => $order->number,
            'order_type' => $order->type,
            'table' => $table?->name,
            'cashier_id' => $cashierId,
            'waiter_id' => $table?->assigned_waiter_id,
            'covers' => $order->covers,
            'lines' => $order->activeLines->map(fn ($l) => [
                'name' => $l->name,
                'quantity' => $l->quantity,
                'unit_price_minor' => $l->unit_price_minor,
                'line_total_minor' => $l->line_total_minor,
            ])->all(),
            'subtotal_minor' => $order->subtotal_minor,
            'discount_minor' => $order->discount_minor,
            'service_charge_minor' => (int) ($order->service_charge_minor ?? 0),
            'tax_minor' => $order->tax_minor,
            'total_minor' => $order->total_minor,
            'payments' => $order->payments->map(fn ($p) => [
                'method' => $p->method,
                'amount_minor' => $p->amount_minor,
                'reference' => $p->reference,
            ])->all(),
            'format' => [
                // 58mm | 80mm | a4
                'width' => (string) $this->settings->published($tenant, 'receipt.width', '80mm'),
                // en | am | bilingual
                'language' => (string) $this->settings->published($tenant, 'receipt.language', 'bilingual'),
                'show_qr' => (bool) $this->settings->published($tenant, 'receipt.show_qr', true),
            ],
            'footer' => $this->settings->published($tenant, 'receipt.footer', 'Thank you! / እናመሰግናለን!'),
            'qr' => $number, // scannable receipt reference (rendered as a QR in the view)
            'issued_at' => now()->toIso8601String(),
        ];
    }
}
