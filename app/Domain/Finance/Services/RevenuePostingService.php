<?php

declare(strict_types=1);

namespace App\Domain\Finance\Services;

use App\Domain\Finance\ChartOfAccounts;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Pms\Models\Folio;
use App\Domain\Pms\Models\FolioPosting;
use App\Domain\Restaurant\Models\Order;
use App\Domain\Restaurant\Models\Payment;
use Illuminate\Support\Carbon;

/**
 * Posts operational revenue into the subledger as balanced journal entries
 * (FIN-01/04). POS: tender debits vs F&B revenue + tax credits. Hotel folio:
 * payment/AR debits vs room/F&B revenue + tax credits. Idempotent per source.
 */
class RevenuePostingService
{
    public function __construct(private readonly LedgerService $ledger) {}

    public function postPosOrder(Order $order): ?JournalEntry
    {
        $tenders = Payment::query()
            ->where('order_id', $order->id)
            ->where('status', 'captured')
            ->selectRaw('method, SUM(amount_minor) AS total')
            ->groupBy('method')
            ->pluck('total', 'method');

        if ($tenders->isEmpty()) {
            return null;
        }

        $lines = [];
        foreach ($tenders as $method => $amount) {
            $lines[] = ['account' => ChartOfAccounts::tenderAccount((string) $method), 'debit' => (int) $amount];
        }

        $revenue = (int) $order->total_minor - (int) $order->tax_minor;
        if ($revenue > 0) {
            $lines[] = ['account' => '4100', 'credit' => $revenue];
        }
        if ((int) $order->tax_minor > 0) {
            $lines[] = ['account' => '2100', 'credit' => (int) $order->tax_minor];
        }

        return $this->ledger->post(
            'pos_order', $order->id, "POS sale {$order->number}",
            $order->paid_at ? Carbon::parse($order->paid_at) : now(),
            "pos:{$order->tenant_id}:{$order->id}", $lines,
        );
    }

    public function postFolioCheckout(Folio $folio): ?JournalEntry
    {
        $byType = FolioPosting::query()
            ->where('folio_id', $folio->id)
            ->selectRaw('type, SUM(amount_minor) AS total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $room = (int) ($byType['room_charge'] ?? 0);
        $fnb = (int) ($byType['pos_charge'] ?? 0);
        $tax = (int) ($byType['tax'] ?? 0);
        $payments = abs((int) ($byType['payment'] ?? 0));
        $receivable = ($room + $fnb + $tax) - $payments;

        if ($room + $fnb + $tax <= 0) {
            return null;
        }

        $lines = [];
        if ($payments > 0) {
            $lines[] = ['account' => '1000', 'debit' => $payments];
        }
        if ($receivable > 0) {
            $lines[] = ['account' => '1100', 'debit' => $receivable]; // transferred to city ledger
        }
        if ($room > 0) {
            $lines[] = ['account' => '4000', 'credit' => $room];
        }
        if ($fnb > 0) {
            $lines[] = ['account' => '4100', 'credit' => $fnb];
        }
        if ($tax > 0) {
            $lines[] = ['account' => '2100', 'credit' => $tax];
        }

        return $this->ledger->post(
            'folio', $folio->id, "Folio settlement #{$folio->id}", now(),
            "folio:{$folio->tenant_id}:{$folio->id}", $lines,
        );
    }
}
