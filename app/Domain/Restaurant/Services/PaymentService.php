<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Services;

use App\Domain\Restaurant\Events\OrderPaid;
use App\Domain\Restaurant\Models\Order;
use App\Domain\Restaurant\Models\Payment;
use App\Domain\Restaurant\Models\Refund;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Tender capture, split payment and refunds (POS-05/06, AT-06). Capture is
 * idempotent on (tenant_id, idempotency_key): a retried request returns the
 * original payment and never double-charges or double-credits the order.
 */
final class PaymentService
{
    public function __construct(private readonly ReceiptService $receipts) {}

    /**
     * Capture one tender against an order. Safe to retry: a repeat of the same
     * idempotency_key is a no-op that returns the existing payment.
     */
    public function capture(Order $order, string $method, int $amountMinor, string $idempotencyKey, ?int $shiftId = null, ?string $reference = null): Payment
    {
        if (in_array($order->status, ['void', 'closed'], true)) {
            throw new RuntimeException('Cannot take payment on a void or closed order.');
        }
        if ($amountMinor <= 0) {
            throw new RuntimeException('Payment amount must be positive.');
        }

        return DB::transaction(function () use ($order, $method, $amountMinor, $idempotencyKey, $shiftId, $reference) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            $existing = Payment::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing; // duplicate request — idempotent
            }

            $payment = Payment::create([
                'order_id' => $locked->id,
                'shift_id' => $shiftId,
                'method' => $method,
                'amount_minor' => $amountMinor,
                'reference' => $reference,
                'idempotency_key' => $idempotencyKey,
                'status' => 'captured',
                'created_by' => Auth::id(),
            ]);

            $this->settle($locked);

            return $payment;
        });
    }

    /** Recompute paid total from captured payments and close the bill when covered. */
    public function settle(Order $order): void
    {
        $paid = (int) Payment::query()
            ->where('order_id', $order->id)
            ->where('status', 'captured')
            ->sum('amount_minor');

        $order->paid_minor = $paid;

        if ($paid >= (int) $order->total_minor && $order->status !== 'paid') {
            $order->status = 'paid';
            $order->paid_at = now();
            $order->save();
            $this->receipts->issue($order->refresh());

            // Let other modules react (e.g. inventory recipe depletion).
            OrderPaid::dispatch($order->refresh());

            return;
        }

        $order->save();
    }

    public function refund(Order $order, int $amountMinor, string $reason, ?int $paymentId = null): Refund
    {
        $paid = (int) Payment::query()->where('order_id', $order->id)->where('status', 'captured')->sum('amount_minor');
        $alreadyRefunded = (int) Refund::query()->where('order_id', $order->id)->sum('amount_minor');

        if ($amountMinor <= 0 || $amountMinor > ($paid - $alreadyRefunded)) {
            throw new RuntimeException('Refund exceeds the refundable amount.');
        }

        return Refund::create([
            'order_id' => $order->id,
            'payment_id' => $paymentId,
            'amount_minor' => $amountMinor,
            'reason' => $reason,
            'approved_by' => Auth::id(),
        ]);
    }
}
