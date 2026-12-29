<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Services;

use App\Domain\Restaurant\Models\Payment;
use App\Domain\Restaurant\Models\Shift;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Cashier shift lifecycle (POS-08): open with float, record cash in/out, close
 * with expected-vs-counted variance reconciled to the payment ledger.
 */
final class ShiftService
{
    public function open(int $outletId, int $openingFloatMinor = 0): Shift
    {
        $already = Shift::query()->where('outlet_id', $outletId)->where('status', 'open')->exists();
        if ($already) {
            throw new RuntimeException('An open shift already exists for this outlet.');
        }

        return Shift::create([
            'outlet_id' => $outletId,
            'cashier_id' => Auth::id(),
            'opening_float_minor' => $openingFloatMinor,
            'status' => 'open',
            'opened_at' => now(),
        ]);
    }

    public function cashMovement(Shift $shift, string $type, int $amountMinor, ?string $reason = null): void
    {
        if (! in_array($type, ['in', 'out'], true)) {
            throw new RuntimeException('Cash movement type must be in or out.');
        }
        $shift->cashMovements()->create(['type' => $type, 'amount_minor' => $amountMinor, 'reason' => $reason]);
    }

    /** Expected cash = float + cash payments in shift + cash-ins − cash-outs. */
    public function expectedCashMinor(Shift $shift): int
    {
        $cashPayments = (int) Payment::query()
            ->where('shift_id', $shift->id)
            ->where('method', 'cash')
            ->where('status', 'captured')
            ->sum('amount_minor');

        $in = (int) $shift->cashMovements()->where('type', 'in')->sum('amount_minor');
        $out = (int) $shift->cashMovements()->where('type', 'out')->sum('amount_minor');

        return (int) $shift->opening_float_minor + $cashPayments + $in - $out;
    }

    public function close(Shift $shift, int $countedCashMinor): Shift
    {
        if (! $shift->isOpen()) {
            throw new RuntimeException('Shift is already closed.');
        }

        $expected = $this->expectedCashMinor($shift);

        $shift->update([
            'expected_cash_minor' => $expected,
            'counted_cash_minor' => $countedCashMinor,
            'variance_minor' => $countedCashMinor - $expected,
            'status' => 'closed',
            'closed_at' => now(),
        ]);

        return $shift->refresh();
    }
}
