<?php

declare(strict_types=1);

namespace App\Domain\Finance\Services;

use App\Domain\Finance\ChartOfAccounts;
use App\Domain\Finance\Exceptions\FinanceException;
use App\Domain\Finance\Models\SupplierInvoice;
use App\Domain\Inventory\Models\PurchaseOrder;
use App\Domain\Inventory\Models\PurchaseOrderLine;
use App\Domain\Inventory\Models\Supplier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Supplier payables with PO match (PRC-05, FIN-03). A duplicate supplier invoice
 * (same supplier + number) is blocked. Matching compares the invoice subtotal to
 * the received-goods value within tolerance; a payable journal entry is posted
 * (Inventory + input tax vs Accounts payable). Payments reduce AP.
 */
class PayablesService
{
    /** Match tolerance in basis points of the received value (1% = 100). */
    private const TOLERANCE_BPS = 100;

    public function __construct(private readonly LedgerService $ledger) {}

    public function enterInvoice(
        Supplier $supplier,
        string $number,
        int $subtotalMinor,
        int $taxMinor,
        Carbon $invoiceDate,
        ?PurchaseOrder $po = null,
        ?Carbon $dueDate = null,
    ): SupplierInvoice {
        $dup = SupplierInvoice::query()->where('supplier_id', $supplier->id)->where('number', $number)->exists();
        if ($dup) {
            throw new FinanceException("Duplicate invoice {$number} for supplier {$supplier->name}.");
        }

        $total = $subtotalMinor + $taxMinor;

        [$status, $notes] = $this->match($po, $subtotalMinor);

        return DB::transaction(function () use ($supplier, $number, $subtotalMinor, $taxMinor, $total, $invoiceDate, $po, $dueDate, $status, $notes) {
            $invoice = SupplierInvoice::create([
                'supplier_id' => $supplier->id,
                'purchase_order_id' => $po?->id,
                'number' => $number,
                'invoice_date' => $invoiceDate->toDateString(),
                'due_date' => $dueDate?->toDateString(),
                'subtotal_minor' => $subtotalMinor,
                'tax_minor' => $taxMinor,
                'total_minor' => $total,
                'status' => $status,
                'match_notes' => $notes,
            ]);

            $lines = [['account' => '1200', 'debit' => $subtotalMinor]]; // Inventory / GRN clearing
            if ($taxMinor > 0) {
                $lines[] = ['account' => '2100', 'debit' => $taxMinor];
            }
            $lines[] = ['account' => '2000', 'credit' => $total];

            $this->ledger->post('supplier_invoice', $invoice->id, "Supplier invoice {$number}", $invoiceDate, "apinv:{$invoice->tenant_id}:{$invoice->id}", $lines);

            return $invoice;
        });
    }

    public function pay(SupplierInvoice $invoice, int $amountMinor, string $method, Carbon $businessDate): SupplierInvoice
    {
        if ($amountMinor <= 0 || $amountMinor > $invoice->outstandingMinor()) {
            throw new FinanceException('Payment exceeds the outstanding invoice balance.');
        }

        return DB::transaction(function () use ($invoice, $amountMinor, $method, $businessDate) {
            $this->ledger->post('payment', $invoice->id, "Payment of invoice {$invoice->number}", $businessDate, "appay:{$invoice->tenant_id}:{$invoice->id}:{$businessDate->toDateString()}:{$amountMinor}", [
                ['account' => '2000', 'debit' => $amountMinor],
                ['account' => ChartOfAccounts::tenderAccount($method), 'credit' => $amountMinor],
            ]);

            $invoice->increment('paid_minor', $amountMinor);
            $invoice->refresh();
            if ($invoice->paid_minor >= $invoice->total_minor) {
                $invoice->update(['status' => 'paid']);
            }

            return $invoice->refresh();
        });
    }

    /** @return array{0:string,1:?string} [status, notes] */
    private function match(?PurchaseOrder $po, int $subtotalMinor): array
    {
        if ($po === null) {
            return ['open', null];
        }

        $received = (int) $po->lines()->get()->sum(fn (PurchaseOrderLine $l) => $l->received_qty_base * $l->unit_cost_minor);
        $tolerance = intdiv($received * self::TOLERANCE_BPS, 10000);

        if (abs($subtotalMinor - $received) <= $tolerance) {
            return ['matched', "Matched to {$po->number} (received value {$received})."];
        }

        return ['disputed', "Variance vs {$po->number}: invoice {$subtotalMinor} vs received {$received}."];
    }
}
