<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Access\Models\AuditEvent;
use App\Domain\Billing\Gateways\ChapaSimulatorGateway;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\Models\PaymentAttempt;
use App\Domain\Billing\Models\ProviderEvent;
use App\Domain\Billing\SubscriptionBilling;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * AT-16 / AT-06 / BIL — Chapa subscription payments via the labelled simulator:
 * verified success activates once; duplicate/forged/wrong-amount/pending never
 * produce a false activation. No real money is involved.
 */
class ChapaSubscriptionBillingTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private SubscriptionBilling $billing;

    private ChapaSimulatorGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
        ChapaSimulatorGateway::reset();
        $this->billing = app(SubscriptionBilling::class);
        $this->gateway = app(ChapaSimulatorGateway::class);
    }

    private function planVersion(string $key = 'hotel_pro'): PlanVersion
    {
        return Plan::where('key', $key)->first()->versions()->where('version', 1)->first();
    }

    private function startAttempt(Tenant $tenant): PaymentAttempt
    {
        $invoice = $this->billing->createInvoice($tenant, $this->planVersion());

        return $this->billing->startCheckout($invoice);
    }

    private function deliverWebhook(string $txRef, bool $validSignature = true, string $status = 'success'): void
    {
        $body = json_encode(['tx_ref' => $txRef, 'event_id' => 'evt-'.$txRef, 'status' => $status]);
        $signature = $validSignature ? $this->gateway->sign($body) : 'forged-signature';

        $this->billing->ingestWebhook($body, $signature);
    }

    public function test_verified_success_activates_the_subscription_once(): void
    {
        $tenant = $this->makeTenant('grand');
        $attempt = $this->startAttempt($tenant);

        $this->deliverWebhook($attempt->tx_ref);

        $this->assertTrue(BillingInvoice::acrossTenants()->find($attempt->billing_invoice_id)->isPaid());
        $this->assertSame('confirmed', PaymentAttempt::acrossTenants()->find($attempt->id)->status);

        $subscription = Subscription::acrossTenants()->where('tenant_id', $tenant->id)->first();
        $this->assertNotNull($subscription);
        $this->assertSame('active', $subscription->state);
    }

    public function test_duplicate_webhook_creates_one_activation(): void
    {
        $tenant = $this->makeTenant('grand');
        $attempt = $this->startAttempt($tenant);

        $this->deliverWebhook($attempt->tx_ref);
        $this->deliverWebhook($attempt->tx_ref); // replay

        $this->assertSame(1, ProviderEvent::where('tx_ref', $attempt->tx_ref)->count());
        $this->assertSame(1, AuditEvent::where('action', 'billing.activated')->count());
        $this->assertSame(1, Subscription::acrossTenants()->where('tenant_id', $tenant->id)->count());
    }

    public function test_forged_signature_is_rejected(): void
    {
        $tenant = $this->makeTenant('grand');
        $attempt = $this->startAttempt($tenant);

        $this->deliverWebhook($attempt->tx_ref, validSignature: false);

        $this->assertFalse(BillingInvoice::acrossTenants()->find($attempt->billing_invoice_id)->isPaid());
        $this->assertFalse((bool) ProviderEvent::where('tx_ref', $attempt->tx_ref)->first()->signature_valid);
        $this->assertSame(0, AuditEvent::where('action', 'billing.activated')->count());
    }

    public function test_wrong_amount_never_activates(): void
    {
        $tenant = $this->makeTenant('grand');
        $attempt = $this->startAttempt($tenant);

        // Provider reports a different (wrong) amount than the stored invoice.
        ChapaSimulatorGateway::program($attempt->tx_ref, status: 'success', amountMinor: 1);

        $this->deliverWebhook($attempt->tx_ref);

        $this->assertFalse(BillingInvoice::acrossTenants()->find($attempt->billing_invoice_id)->isPaid());
        $this->assertSame('failed', PaymentAttempt::acrossTenants()->find($attempt->id)->status);
        $this->assertSame(1, AuditEvent::where('action', 'billing.payment_mismatch')->count());
    }

    public function test_pending_is_not_treated_as_paid(): void
    {
        $tenant = $this->makeTenant('grand');
        $attempt = $this->startAttempt($tenant);

        ChapaSimulatorGateway::program($attempt->tx_ref, status: 'pending');
        $this->deliverWebhook($attempt->tx_ref, status: 'pending');

        $this->assertFalse(BillingInvoice::acrossTenants()->find($attempt->billing_invoice_id)->isPaid());
        $this->assertSame('pending', PaymentAttempt::acrossTenants()->find($attempt->id)->status);
    }
}
