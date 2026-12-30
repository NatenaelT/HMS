<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Access\Audit;
use App\Domain\Billing\Exceptions\BillingException;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\Models\CreditNote;
use App\Domain\Billing\Models\Refund;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;

/**
 * Controlled refunds & credit notes (spec §26). Request → approve → complete.
 * A refund is never "completed" before actual provider confirmation or an
 * authorised documented settlement; amounts are bounded by the paid total minus
 * refunds already in flight; all records are preserved.
 */
final class RefundService
{
    public function __construct(private readonly TenantContext $context) {}

    public function request(BillingInvoice $invoice, int $amountMinor, int $requestedBy, ?string $reason = null): Refund
    {
        if (! $invoice->isPaid()) {
            throw new BillingException('Only a paid invoice can be refunded.');
        }
        if ($amountMinor <= 0) {
            throw new BillingException('Refund amount must be positive.');
        }

        $tenant = Tenant::findOrFail($invoice->tenant_id);

        return $this->context->withTenant($tenant, function () use ($invoice, $amountMinor, $requestedBy, $reason) {
            $alreadyOutstanding = Refund::where('billing_invoice_id', $invoice->id)
                ->whereIn('status', [Refund::STATUS_REQUESTED, Refund::STATUS_APPROVED, Refund::STATUS_COMPLETED])
                ->sum('amount_minor');

            if ($amountMinor + (int) $alreadyOutstanding > (int) $invoice->amount_minor) {
                throw new BillingException('Refund exceeds the remaining refundable balance.');
            }

            $refund = Refund::create([
                'billing_invoice_id' => $invoice->id,
                'amount_minor' => $amountMinor,
                'currency' => $invoice->currency,
                'reason' => $reason,
                'status' => Refund::STATUS_REQUESTED,
                'requested_by' => $requestedBy,
            ]);

            Audit::record('billing.refund.requested', $invoice->tenant_id, 'refund', (string) $refund->id, $reason, [
                'amount_minor' => $amountMinor,
            ]);

            return $refund;
        });
    }

    /** Approve a requested refund; approver must differ from the requester. */
    public function approve(Refund $refund, int $approvedBy): Refund
    {
        if ($refund->status !== Refund::STATUS_REQUESTED) {
            throw new BillingException('Only a requested refund can be approved.');
        }
        if ((int) $refund->requested_by === $approvedBy) {
            throw new BillingException('Separation of duties: the approver must differ from the requester.');
        }

        return $this->onTenant($refund, function () use ($refund, $approvedBy) {
            $refund->update(['status' => Refund::STATUS_APPROVED, 'approved_by' => $approvedBy, 'approved_at' => now()]);
            Audit::record('billing.refund.approved', $refund->tenant_id, 'refund', (string) $refund->id, null, ['approved_by' => $approvedBy]);

            return $refund->refresh();
        });
    }

    /**
     * Mark an approved refund completed — ONLY with an actual provider/settlement
     * reference (spec §26: never completed before confirmation).
     */
    public function complete(Refund $refund, string $providerReference): Refund
    {
        if ($refund->status !== Refund::STATUS_APPROVED) {
            throw new BillingException('Only an approved refund can be completed.');
        }
        if (trim($providerReference) === '') {
            throw new BillingException('A provider/settlement reference is required to complete a refund.');
        }

        return $this->onTenant($refund, function () use ($refund, $providerReference) {
            $refund->update([
                'status' => Refund::STATUS_COMPLETED,
                'provider_reference' => $providerReference,
                'completed_at' => now(),
            ]);
            Audit::record('billing.refund.completed', $refund->tenant_id, 'refund', (string) $refund->id, null, [
                'provider_reference' => $providerReference,
            ]);

            return $refund->refresh();
        });
    }

    /** Issue a credit note (optionally tied to a refund) against an invoice. */
    public function issueCreditNote(BillingInvoice $invoice, int $amountMinor, int $issuedBy, ?string $reason = null, ?Refund $refund = null): CreditNote
    {
        if ($amountMinor <= 0) {
            throw new BillingException('Credit note amount must be positive.');
        }

        $tenant = Tenant::findOrFail($invoice->tenant_id);

        return $this->context->withTenant($tenant, function () use ($invoice, $amountMinor, $issuedBy, $reason, $refund) {
            $note = CreditNote::create([
                'billing_invoice_id' => $invoice->id,
                'refund_id' => $refund?->id,
                'credit_no' => 'CN-'.$invoice->tenant_id.'-'.now()->format('ymdHis').'-'.Str::upper(Str::random(4)),
                'amount_minor' => $amountMinor,
                'currency' => $invoice->currency,
                'reason' => $reason,
                'status' => CreditNote::STATUS_ISSUED,
                'issued_by' => $issuedBy,
            ]);

            Audit::record('billing.credit_note.issued', $invoice->tenant_id, 'credit_note', (string) $note->id, $reason, [
                'amount_minor' => $amountMinor, 'credit_no' => $note->credit_no,
            ]);

            return $note;
        });
    }

    private function onTenant(Refund $refund, callable $fn): mixed
    {
        $tenant = Tenant::findOrFail($refund->tenant_id);

        return $this->context->withTenant($tenant, $fn);
    }
}
