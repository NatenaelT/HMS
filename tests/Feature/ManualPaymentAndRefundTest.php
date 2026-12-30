<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Billing\Exceptions\BillingException;
use App\Domain\Billing\ManualPaymentService;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\Models\Refund;
use App\Domain\Billing\Models\SubscriptionReceipt;
use App\Domain\Billing\RefundService;
use App\Domain\Billing\SubscriptionBilling;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Spec §25/§26 — manual payments (entry/approval separation) and controlled
 * refunds/credit notes (bounded, provider-confirmed completion).
 */
class ManualPaymentAndRefundTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    private function version(): PlanVersion
    {
        return Plan::where('key', 'restaurant_lite')->firstOrFail()->versions()->where('version', 1)->firstOrFail();
    }

    private function invoice(Tenant $tenant): BillingInvoice
    {
        return app(SubscriptionBilling::class)->createInvoice($tenant, $this->version());
    }

    private function user(string $email): User
    {
        return User::create(['name' => $email, 'email' => $email, 'password' => Hash::make('password')]);
    }

    public function test_manual_payment_record_then_approve_activates(): void
    {
        $tenant = $this->makeTenant('mp');
        $invoice = $this->invoice($tenant);
        $clerk = $this->user('clerk@mp.test');
        $manager = $this->user('manager@mp.test');
        $service = app(ManualPaymentService::class);

        $payment = $service->record($invoice, (int) $invoice->amount_minor, 'BANK-REF-1', $clerk->id);
        $service->approve($payment, $manager->id);

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertDatabaseHas('subscriptions', ['tenant_id' => $tenant->id, 'state' => 'active']);
        $this->assertSame(1, SubscriptionReceipt::acrossTenants()->where('billing_invoice_id', $invoice->id)->count());
    }

    public function test_self_approval_is_blocked(): void
    {
        $tenant = $this->makeTenant('mp2');
        $invoice = $this->invoice($tenant);
        $clerk = $this->user('clerk@mp2.test');
        $service = app(ManualPaymentService::class);

        $payment = $service->record($invoice, (int) $invoice->amount_minor, 'BANK-REF-2', $clerk->id);

        $this->expectException(BillingException::class);
        $service->approve($payment, $clerk->id);
    }

    public function test_duplicate_reference_is_rejected(): void
    {
        $tenant = $this->makeTenant('mp3');
        $invoice = $this->invoice($tenant);
        $clerk = $this->user('clerk@mp3.test');
        $service = app(ManualPaymentService::class);

        $service->record($invoice, 1000, 'DUP-REF', $clerk->id);

        $this->expectException(QueryException::class);
        $service->record($invoice, 1000, 'DUP-REF', $clerk->id);
    }

    public function test_refund_is_bounded_and_completed_only_with_reference(): void
    {
        $tenant = $this->makeTenant('rf');
        $invoice = $this->invoice($tenant);
        $clerk = $this->user('clerk@rf.test');
        $manager = $this->user('manager@rf.test');

        app(ManualPaymentService::class)->approve(
            app(ManualPaymentService::class)->record($invoice, (int) $invoice->amount_minor, 'RF-PAID', $clerk->id),
            $manager->id,
        );
        $invoice->refresh();

        $refunds = app(RefundService::class);

        // Over-refund is rejected.
        try {
            $refunds->request($invoice, (int) $invoice->amount_minor + 1, $clerk->id);
            $this->fail('over-refund should be rejected');
        } catch (BillingException) {
        }

        $refund = $refunds->request($invoice, (int) $invoice->amount_minor, $clerk->id, 'duplicate charge');
        $this->assertSame(Refund::STATUS_REQUESTED, $refund->status);

        // Separation of duties on approval.
        try {
            $refunds->approve($refund, $clerk->id);
            $this->fail('self-approval should be rejected');
        } catch (BillingException) {
        }

        $refund = $refunds->approve($refund, $manager->id);

        // Cannot complete without a provider reference.
        try {
            $refunds->complete($refund, '   ');
            $this->fail('completion without reference should be rejected');
        } catch (BillingException) {
        }

        $refund = $refunds->complete($refund, 'CHAPA-RF-XYZ');
        $this->assertSame(Refund::STATUS_COMPLETED, $refund->status);
        $this->assertSame('CHAPA-RF-XYZ', $refund->provider_reference);
    }

    public function test_credit_note_issued(): void
    {
        $tenant = $this->makeTenant('cn');
        $invoice = $this->invoice($tenant);
        $issuer = $this->user('issuer@cn.test');

        $note = app(RefundService::class)->issueCreditNote($invoice, 5000, $issuer->id, 'goodwill');

        $this->assertDatabaseHas('subscription_credit_notes', ['id' => $note->id, 'tenant_id' => $tenant->id, 'amount_minor' => 5000, 'status' => 'issued']);
    }
}
