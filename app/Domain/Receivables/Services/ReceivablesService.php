<?php

declare(strict_types=1);

namespace App\Domain\Receivables\Services;

use App\Domain\Access\Audit;
use App\Domain\Crm\Models\Customer;
use App\Domain\Finance\ChartOfAccounts;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Receivables\Exceptions\ReceivableException;
use App\Domain\Receivables\Models\ReceivableInvoice;
use App\Domain\Receivables\Models\ReceivablePayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Accounts Receivable domain service. Runs inside the active tenant context and
 * posts to the shared general ledger via LedgerService:
 *   issue   → Dr 1100 (AR)         Cr 4200 (Other revenue)
 *   receipt → Dr tender account    Cr 1100 (AR)
 * Both postings are balanced and idempotent (source_key). Money never floats.
 */
class ReceivablesService
{
    public function __construct(private readonly LedgerService $ledger) {}

    /** @param array<string, mixed> $data */
    public function issueInvoice(array $data): ReceivableInvoice
    {
        $amount = (int) $data['amount_minor'];
        if ($amount <= 0) {
            throw new ReceivableException('Invoice amount must be positive.');
        }

        $customerId = $this->resolveCustomerId($data['customer_id'] ?? null);
        $issueDate = isset($data['issue_date']) ? Carbon::parse($data['issue_date']) : now();

        return DB::transaction(function () use ($data, $amount, $customerId, $issueDate) {
            $invoice = ReceivableInvoice::create([
                'reference' => $this->nextReference(),
                'customer_id' => $customerId,
                'customer_name' => $data['customer_name'],
                'issue_date' => $issueDate->toDateString(),
                'due_date' => isset($data['due_date']) ? Carbon::parse($data['due_date'])->toDateString() : null,
                'amount_minor' => $amount,
                'status' => 'open',
                'description' => $data['description'] ?? null,
            ]);

            $this->ledger->post('ar_invoice', $invoice->id, "AR invoice {$invoice->reference}", $issueDate,
                'ar:inv:'.$invoice->id, [
                    ['account' => '1100', 'debit' => $amount],
                    ['account' => '4200', 'credit' => $amount],
                ]);

            Audit::record('receivables.invoice.issued', $invoice->tenant_id, 'receivable_invoice', (string) $invoice->id, null, [
                'reference' => $invoice->reference,
                'amount_minor' => $amount,
            ]);

            return $invoice;
        });
    }

    /** @param array<string, mixed> $data */
    public function recordPayment(ReceivableInvoice $invoice, array $data): ReceivablePayment
    {
        if ($invoice->status === 'void') {
            throw new ReceivableException("Invoice {$invoice->reference} is void.");
        }

        $amount = (int) $data['amount_minor'];
        if ($amount <= 0) {
            throw new ReceivableException('Payment amount must be positive.');
        }
        if ($amount > $invoice->outstandingMinor()) {
            throw new ReceivableException('Payment exceeds the outstanding balance.');
        }

        $method = $data['method'] ?? 'cash';
        $receivedOn = isset($data['received_on']) ? Carbon::parse($data['received_on']) : now();

        return DB::transaction(function () use ($invoice, $data, $amount, $method, $receivedOn) {
            $payment = $invoice->payments()->create([
                'amount_minor' => $amount,
                'method' => $method,
                'reference' => $data['reference'] ?? null,
                'received_on' => $receivedOn->toDateString(),
            ]);

            $invoice->paid_minor += $amount;
            $invoice->status = $invoice->paid_minor >= $invoice->amount_minor ? 'paid' : 'part_paid';
            $invoice->save();

            $this->ledger->post('ar_payment', $payment->id, "AR receipt {$invoice->reference}", $receivedOn,
                'ar:pay:'.$payment->id, [
                    ['account' => ChartOfAccounts::tenderAccount($method), 'debit' => $amount],
                    ['account' => '1100', 'credit' => $amount],
                ]);

            Audit::record('receivables.payment.recorded', $invoice->tenant_id, 'receivable_payment', (string) $payment->id, null, [
                'invoice' => $invoice->reference,
                'amount_minor' => $amount,
            ]);

            return $payment;
        });
    }

    public function void(ReceivableInvoice $invoice): ReceivableInvoice
    {
        if ($invoice->paid_minor > 0) {
            throw new ReceivableException('A partly-paid invoice cannot be voided; issue a credit note instead.');
        }
        $invoice->status = 'void';
        $invoice->save();

        Audit::record('receivables.invoice.voided', $invoice->tenant_id, 'receivable_invoice', (string) $invoice->id);

        return $invoice;
    }

    private function resolveCustomerId(mixed $customerId): ?int
    {
        if ($customerId === null) {
            return null;
        }

        return Customer::query()->whereKey($customerId)->value('id');
    }

    private function nextReference(): string
    {
        return DB::transaction(function () {
            $last = ReceivableInvoice::query()->lockForUpdate()->orderByDesc('id')->value('reference');
            $n = ($last !== null && Str::startsWith($last, 'AR-')) ? (int) Str::after($last, 'AR-') : 0;

            return 'AR-'.str_pad((string) ($n + 1), 5, '0', STR_PAD_LEFT);
        });
    }
}
