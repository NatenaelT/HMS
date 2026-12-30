<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Reports;

use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\Models\SubscriptionReceipt;
use Carbon\CarbonImmutable;

/**
 * Financial reports (spec §32): revenue, outstanding and reconciliation. Every
 * report reconciles to verified records — issued receipts and persisted invoice
 * state — so the numbers match money actually taken. Rows are returned for the
 * UI and serialised to CSV for download (Excel opens CSV natively; a PDF can be
 * printed from the report view).
 */
final class FinancialReportService
{
    /** @return array<int, array<string, mixed>> issued receipts in the window (verified revenue) */
    public function revenue(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return SubscriptionReceipt::acrossTenants()
            ->whereBetween('issued_at', [$from, $to])
            ->orderBy('issued_at')
            ->get()
            ->map(fn (SubscriptionReceipt $r) => [
                'receipt_no' => $r->receipt_no,
                'tenant_id' => $r->tenant_id,
                'issued_at' => $r->issued_at?->toDateTimeString(),
                'method' => $r->method,
                'reference' => $r->provider_reference,
                'amount_minor' => $r->amount_minor,
                'currency' => $r->currency,
            ])->all();
    }

    /** @return array<int, array<string, mixed>> invoices not yet collected */
    public function outstanding(): array
    {
        return BillingInvoice::acrossTenants()
            ->whereIn('status', ['open', 'pending'])
            ->orderBy('created_at')
            ->get()
            ->map(fn (BillingInvoice $i) => [
                'invoice_no' => $i->invoice_no,
                'tenant_id' => $i->tenant_id,
                'created_at' => $i->created_at?->toDateTimeString(),
                'status' => $i->status,
                'amount_minor' => $i->amount_minor,
                'currency' => $i->currency,
            ])->all();
    }

    /**
     * Reconciliation: each paid invoice should have exactly one receipt.
     * Flags any paid invoice missing a receipt (a gap to investigate).
     *
     * @return array<int, array<string, mixed>>
     */
    public function reconciliation(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $receiptsByInvoice = SubscriptionReceipt::acrossTenants()
            ->whereBetween('issued_at', [$from, $to])
            ->get()
            ->keyBy('billing_invoice_id');

        return BillingInvoice::acrossTenants()
            ->where('status', 'paid')
            ->whereBetween('paid_at', [$from, $to])
            ->orderBy('paid_at')
            ->get()
            ->map(fn (BillingInvoice $i) => [
                'invoice_no' => $i->invoice_no,
                'tenant_id' => $i->tenant_id,
                'paid_at' => $i->paid_at?->toDateTimeString(),
                'amount_minor' => $i->amount_minor,
                'currency' => $i->currency,
                'has_receipt' => $receiptsByInvoice->has($i->id) ? 'yes' : 'MISSING',
            ])->all();
    }

    /**
     * Serialise report rows to CSV. Values are escaped (quotes doubled, fields
     * quoted) so commas or quotes in data never corrupt the file.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function toCsv(array $rows): string
    {
        if ($rows === []) {
            return "\n";
        }

        $headers = array_keys($rows[0]);
        $lines = [$this->csvLine($headers)];
        foreach ($rows as $row) {
            $lines[] = $this->csvLine(array_map(static fn ($v) => (string) ($v ?? ''), $row));
        }

        return implode("\r\n", $lines)."\r\n";
    }

    /** @param array<int, string> $fields */
    private function csvLine(array $fields): string
    {
        return implode(',', array_map(
            static fn (string $f) => '"'.str_replace('"', '""', $f).'"',
            $fields,
        ));
    }
}
