<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Access\Audit;
use App\Domain\Billing\Exceptions\BillingException;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\Models\ManualPayment;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;

/**
 * Authorised manual (non-Chapa) payments with entry/approval separation (spec
 * §25). Entry records evidence; a DIFFERENT authorised user approves, which
 * settles the invoice through the verified-payment path. Duplicate references are
 * impossible (unique) and nothing activates without approval.
 */
final class ManualPaymentService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionBilling $billing,
    ) {}

    public function record(BillingInvoice $invoice, int $amountMinor, string $reference, int $recordedBy, array $opts = []): ManualPayment
    {
        if ($amountMinor <= 0) {
            throw new BillingException('Manual payment amount must be positive.');
        }

        $tenant = Tenant::findOrFail($invoice->tenant_id);

        return $this->context->withTenant($tenant, function () use ($invoice, $amountMinor, $reference, $recordedBy, $opts) {
            $payment = ManualPayment::create([
                'billing_invoice_id' => $invoice->id,
                'amount_minor' => $amountMinor,
                'currency' => $invoice->currency,
                'method' => $opts['method'] ?? 'bank_transfer',
                'reference' => $reference,
                'evidence_note' => $opts['evidence_note'] ?? null,
                'paid_on' => $opts['paid_on'] ?? null,
                'status' => ManualPayment::STATUS_RECORDED,
                'recorded_by' => $recordedBy,
            ]);

            Audit::record('billing.manual_payment.recorded', $invoice->tenant_id, 'manual_payment', (string) $payment->id, null, [
                'reference' => $reference, 'amount_minor' => $amountMinor,
            ]);

            return $payment;
        });
    }

    /**
     * Approve a recorded manual payment. The approver MUST differ from the
     * recorder (separation of duties). On approval the invoice is settled via the
     * shared verified-payment path (activation + receipt).
     */
    public function approve(ManualPayment $payment, int $approvedBy): ManualPayment
    {
        if ($payment->status !== ManualPayment::STATUS_RECORDED) {
            throw new BillingException('Only a recorded manual payment can be approved.');
        }

        if ((int) $payment->recorded_by === $approvedBy) {
            throw new BillingException('Separation of duties: the approver must differ from the recorder.');
        }

        $tenant = Tenant::findOrFail($payment->tenant_id);

        return $this->context->withTenant($tenant, function () use ($payment, $approvedBy) {
            $invoice = BillingInvoice::findOrFail($payment->billing_invoice_id);

            $this->billing->settleManual($invoice, $payment->method, $payment->reference);

            $payment->update([
                'status' => ManualPayment::STATUS_APPROVED,
                'approved_by' => $approvedBy,
                'approved_at' => now(),
            ]);

            Audit::record('billing.manual_payment.approved', $payment->tenant_id, 'manual_payment', (string) $payment->id, null, [
                'approved_by' => $approvedBy, 'reference' => $payment->reference,
            ]);

            return $payment->refresh();
        });
    }

    public function reject(ManualPayment $payment, int $actor, ?string $reason = null): ManualPayment
    {
        if ($payment->status !== ManualPayment::STATUS_RECORDED) {
            throw new BillingException('Only a recorded manual payment can be rejected.');
        }

        $tenant = Tenant::findOrFail($payment->tenant_id);

        return $this->context->withTenant($tenant, function () use ($payment, $actor, $reason) {
            $payment->update(['status' => ManualPayment::STATUS_REJECTED, 'approved_by' => $actor, 'approved_at' => now()]);
            Audit::record('billing.manual_payment.rejected', $payment->tenant_id, 'manual_payment', (string) $payment->id, $reason);

            return $payment->refresh();
        });
    }
}
