<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Services;

use App\Domain\Restaurant\Models\Order;
use App\Domain\Restaurant\Models\Receipt;
use Illuminate\Support\Str;

/**
 * Immutable fiscal receipts. The first issue for an order is the original; any
 * later call is a clearly-marked reprint/copy (POS-07).
 */
final class ReceiptService
{
    public function issue(Order $order): Receipt
    {
        $existing = Receipt::query()->where('order_id', $order->id)->whereNull('copy_of')->first();
        if ($existing) {
            return $this->reprint($existing);
        }

        $order->loadMissing('activeLines', 'payments');

        return Receipt::create([
            'order_id' => $order->id,
            'number' => 'R-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),
            'payload' => $this->snapshot($order),
        ]);
    }

    public function reprint(Receipt $original): Receipt
    {
        return Receipt::create([
            'order_id' => $original->order_id,
            'number' => $original->number.'-C'.(Receipt::where('copy_of', $original->id)->count() + 1),
            'payload' => $original->payload,
            'copy_of' => $original->id,
        ]);
    }

    private function snapshot(Order $order): array
    {
        return [
            'order_number' => $order->number,
            'lines' => $order->activeLines->map(fn ($l) => [
                'name' => $l->name,
                'quantity' => $l->quantity,
                'line_total_minor' => $l->line_total_minor,
            ])->all(),
            'subtotal_minor' => $order->subtotal_minor,
            'discount_minor' => $order->discount_minor,
            'tax_minor' => $order->tax_minor,
            'total_minor' => $order->total_minor,
            'payments' => $order->payments->map(fn ($p) => [
                'method' => $p->method,
                'amount_minor' => $p->amount_minor,
            ])->all(),
            'issued_at' => now()->toIso8601String(),
        ];
    }
}
