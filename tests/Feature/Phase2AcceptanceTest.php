<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Billing\ManualPaymentService;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\Models\Refund;
use App\Domain\Billing\RefundService;
use App\Domain\Billing\SubscriptionBilling;
use App\Domain\Commercial\AddonLifecycleService;
use App\Domain\Commercial\Models\Addon;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\PlanChangeService;
use App\Domain\Commercial\QuotaService;
use App\Domain\Commercial\Reports\FinancialReportService;
use App\Domain\Commercial\SubscriptionMaintenanceService;
use App\Domain\Notifications\NotificationComposer;
use App\Domain\Sales\SalesPipelineService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 2 acceptance-test pack (spec §40). End-to-end acceptance scenarios for
 * the commercial activation phase, mapped to the SRS acceptance criteria. The
 * forged-webhook / wrong-amount / duplicate Chapa criteria are proven in
 * ChapaSubscriptionBillingTest; this pack covers the commercial journeys that
 * cross modules. Everything runs on the labelled simulator — no real money.
 */
class Phase2AcceptanceTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function admin(): User
    {
        return User::where('email', 'platform@betanor.test')->firstOrFail();
    }

    private function monthlyVersion(): PlanVersion
    {
        return PlanVersion::where('state', 'published')->where('billing_period', 'monthly')->firstOrFail();
    }

    private function subscribe(Tenant $tenant, PlanVersion $version, array $overrides = []): Subscription
    {
        return $this->withinTenant($tenant, fn () => Subscription::create(array_merge([
            'plan_version_id' => $version->id,
            'state' => 'active',
            'current_period_end' => now()->addMonth(),
        ], $overrides)));
    }

    /** AT — a verified (here, authorised manual) payment activates and issues a receipt. */
    public function test_at_payment_activates_and_issues_receipt(): void
    {
        $tenant = $this->makeTenant('at-pay');
        $billing = app(SubscriptionBilling::class);
        $invoice = $billing->createInvoice($tenant, $this->monthlyVersion());

        $this->assertTrue($billing->settleManual($invoice, 'bank', 'AT-REF'));
        $this->assertDatabaseHas('subscriptions', ['tenant_id' => $tenant->id, 'state' => 'active']);
        $this->assertDatabaseHas('subscription_receipts', ['tenant_id' => $tenant->id, 'billing_invoice_id' => $invoice->id]);
    }

    /** AT — a trial lapses to expired on the maintenance sweep. */
    public function test_at_trial_expires_on_sweep(): void
    {
        $tenant = $this->makeTenant('at-trial');
        $this->subscribe($tenant, $this->monthlyVersion(), [
            'state' => 'trial', 'trial_ends_at' => now()->subDay(), 'current_period_end' => null,
        ]);

        $counts = app(SubscriptionMaintenanceService::class)->sweepDue();
        $this->assertGreaterThanOrEqual(1, $counts['trials_expired']);
        $this->assertDatabaseHas('subscriptions', ['tenant_id' => $tenant->id, 'state' => 'expired']);
    }

    /** AT — a renewal invoice is raised for the current plan. */
    public function test_at_renewal_invoice_is_raised(): void
    {
        $tenant = $this->makeTenant('at-renew');
        $sub = $this->subscribe($tenant, $this->monthlyVersion(), ['current_period_end' => now()->addDays(3)]);

        $invoice = app(SubscriptionMaintenanceService::class)->createRenewalInvoice($sub);
        $this->assertSame('open', $invoice->status);
        $this->assertSame((int) $this->monthlyVersion()->price_minor, $invoice->amount_minor);
    }

    /** AT — an upgrade invoice, once paid, moves the subscription to the target plan. */
    public function test_at_upgrade_changes_plan_after_payment(): void
    {
        $tenant = $this->makeTenant('at-upgrade');
        $versions = PlanVersion::where('state', 'published')->where('billing_period', 'monthly')->orderBy('price_minor')->get();
        $this->assertGreaterThanOrEqual(2, $versions->count(), 'need two monthly plans');
        [$cheap, $dear] = [$versions->first(), $versions->last()];

        $sub = $this->subscribe($tenant, $cheap);
        $invoice = app(PlanChangeService::class)->startUpgrade($sub, $dear, 'monthly');
        $this->assertNotNull($invoice);

        app(SubscriptionBilling::class)->settleManual($invoice, 'bank', 'AT-UP');
        $this->assertSame($dear->id, $sub->refresh()->plan_version_id);
    }

    /** AT — a scheduled downgrade is applied when due. */
    public function test_at_scheduled_downgrade_applies_when_due(): void
    {
        $tenant = $this->makeTenant('at-down');
        $versions = PlanVersion::where('state', 'published')->where('billing_period', 'monthly')->orderBy('price_minor')->get();
        [$cheap, $dear] = [$versions->first(), $versions->last()];

        $sub = $this->subscribe($tenant, $dear, ['current_period_end' => now()->subMinute()]);
        app(PlanChangeService::class)->scheduleDowngrade($sub, $cheap, 'cost');

        $applied = app(PlanChangeService::class)->applyDue(now());
        $this->assertGreaterThanOrEqual(1, $applied);
        $this->assertSame($cheap->id, $sub->refresh()->plan_version_id);
    }

    /** AT — an authorised manual payment settles an invoice (separation of duties). */
    public function test_at_manual_payment_settles_invoice(): void
    {
        $tenant = $this->makeTenant('at-manual');
        $billing = app(SubscriptionBilling::class);
        $invoice = $billing->createInvoice($tenant, $this->monthlyVersion());

        $manual = app(ManualPaymentService::class);
        $recorder = $this->makeMember($tenant, 'tenant_owner', 'rec@at-manual.test');
        $approver = $this->admin();

        $payment = $manual->record($invoice, $invoice->amount_minor, 'TT-001', $recorder->id);
        $manual->approve($payment, $approver->id);

        $this->assertTrue($invoice->refresh()->isPaid());
    }

    /** AT — a refund against a paid invoice completes. */
    public function test_at_refund_completes(): void
    {
        $tenant = $this->makeTenant('at-refund');
        $billing = app(SubscriptionBilling::class);
        $invoice = $billing->createInvoice($tenant, $this->monthlyVersion());
        $billing->settleManual($invoice, 'bank', 'AT-RF');

        $refunds = app(RefundService::class);
        $requester = $this->makeMember($tenant, 'tenant_owner', 'req@at-refund.test');
        $approver = $this->admin();
        $refund = $refunds->request($invoice->refresh(), 5000, $requester->id, 'overcharge');
        $refunds->approve($refund, $approver->id);
        $done = $refunds->complete($refund, 'CHAPA-RF-1');

        $this->assertSame('completed', $done->status);
    }

    /** AT — reconciliation flags a paid invoice that has no receipt. */
    public function test_at_reconciliation_flags_missing_receipt(): void
    {
        $tenant = $this->makeTenant('at-recon');
        // A paid invoice with NO receipt (a gap to investigate).
        $invoice = $this->withinTenant($tenant, fn () => BillingInvoice::create([
            'plan_version_id' => $this->monthlyVersion()->id,
            'invoice_no' => 'GAP-1', 'amount_minor' => 10000, 'currency' => 'ETB',
            'status' => 'paid', 'paid_at' => now(), 'snapshot' => [],
        ]));

        $rows = app(FinancialReportService::class)->reconciliation(Carbon::now()->subDay()->toImmutable(), Carbon::now()->addDay()->toImmutable());
        $gap = collect($rows)->firstWhere('invoice_no', 'GAP-1');
        $this->assertNotNull($gap);
        $this->assertSame('MISSING', $gap['has_receipt']);
    }

    /** AT — a won sales opportunity converts into a live tenant. */
    public function test_at_sales_conversion_creates_tenant(): void
    {
        $pipeline = app(SalesPipelineService::class);
        $lead = $pipeline->createLead(['company_name' => 'Acceptance Hotels']);
        $pipeline->qualifyLead($lead);
        $opp = $pipeline->openOpportunity($lead, ['plan_version_id' => $this->monthlyVersion()->id]);
        $pipeline->advanceStage($opp, 'quotation');
        $pipeline->advanceStage($opp, 'negotiation');
        $pipeline->markWon($opp);

        $tenant = $pipeline->convertToTenant($opp, ['slug' => 'acceptance-hotels', 'owner_email' => 'o@acceptance.test'], $this->admin()->id);
        $this->assertSame($tenant->id, $opp->refresh()->tenant_id);
    }

    /** AT — an add-on grants capacity only after its payment is verified. */
    public function test_at_addon_grants_capacity_after_payment(): void
    {
        $tenant = $this->makeTenant('at-addon');
        $version = Plan::where('key', 'restaurant_lite')->first()->versions()->where('version', 1)->first();
        $this->subscribe($tenant, $version);
        $addon = Addon::where('code', 'extra_pos')->firstOrFail();

        $quota = app(QuotaService::class);
        $base = $quota->hardLimit($tenant, 'pos_devices');

        $result = app(AddonLifecycleService::class)->purchase($tenant, $addon, 2);
        $this->assertSame($base, $quota->hardLimit($tenant, 'pos_devices')); // pending: no grant

        app(SubscriptionBilling::class)->settleManual($result['invoice'], 'bank', 'AT-ADD');
        $this->assertSame($base + 2, $quota->hardLimit($tenant, 'pos_devices'));
    }

    /** AT — Phase 2 events render in Amharic as well as English. */
    public function test_at_notifications_are_bilingual(): void
    {
        $composer = app(NotificationComposer::class);
        $en = $composer->render('payment.received', 'en', ['amount' => '100 ETB']);
        $am = $composer->render('payment.received', 'am', ['amount' => '100 ETB']);

        $this->assertNotSame($en['title'], $am['title']);
        $this->assertStringContainsString('100 ETB', $am['body']);
    }

    /** AT — the commercial site and server-priced pricing are reachable (mobile-first). */
    public function test_at_commercial_pricing_is_public(): void
    {
        $this->get('http://hospitality.betanor.et/pricing')->assertOk();
    }
}
