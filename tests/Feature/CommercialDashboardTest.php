<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Billing\SubscriptionBilling;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Reports\CommercialMetricsService;
use App\Domain\Commercial\Reports\FinancialReportService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Spec §30/§32 — platform billing dashboard and financial reports reconcile to
 * VERIFIED records only (issued receipts, persisted invoice state), and exports
 * are permission-gated.
 */
class CommercialDashboardTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private string $adminBase = 'http://hospitality-admin.betanor.et';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function admin(): User
    {
        return User::where('email', 'platform@betanor.test')->firstOrFail();
    }

    private function metrics(): CommercialMetricsService
    {
        return app(CommercialMetricsService::class);
    }

    private function publishedMonthlyVersion(): PlanVersion
    {
        return PlanVersion::where('state', 'published')->where('billing_period', 'monthly')->firstOrFail();
    }

    /** Settle a fresh monthly invoice for a new tenant → paid invoice + receipt + active sub. */
    private function settleFor(string $slug): array
    {
        $tenant = $this->makeTenant($slug);
        $version = $this->publishedMonthlyVersion();
        $billing = app(SubscriptionBilling::class);
        $invoice = $billing->createInvoice($tenant, $version);
        $billing->settleManual($invoice, 'bank', 'REF-'.$slug);

        return [$tenant, $version, $invoice->refresh()];
    }

    public function test_collected_and_mrr_reflect_a_verified_payment(): void
    {
        $before = $this->metrics()->dashboard();

        [$tenant, $version] = $this->settleFor('revco');

        $after = $this->metrics()->dashboard();

        // Collected grew by exactly the invoice amount; MRR by the monthly price.
        $this->assertSame($before['collected_minor'] + $version->price_minor, $after['collected_minor']);
        $this->assertSame($before['mrr_minor'] + (int) $version->price_minor, $after['mrr_minor']);
        $this->assertSame($after['mrr_minor'] * 12, $after['arr_minor']);
        $this->assertGreaterThan($before['active_subscriptions'], $after['active_subscriptions']);
    }

    public function test_outstanding_counts_only_unpaid_invoices(): void
    {
        $tenant = $this->makeTenant('openco');
        $version = $this->publishedMonthlyVersion();
        app(SubscriptionBilling::class)->createInvoice($tenant, $version); // left 'open'

        $reports = app(FinancialReportService::class);
        $outstanding = $reports->outstanding();

        $this->assertNotEmpty($outstanding);
        $this->assertContains('open', array_column($outstanding, 'status'));
    }

    public function test_revenue_report_and_csv_contain_the_receipt(): void
    {
        [$tenant] = $this->settleFor('csvco');
        $reports = app(FinancialReportService::class);

        $rows = $reports->revenue(CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addDay());
        $this->assertNotEmpty($rows);

        $csv = $reports->toCsv($rows);
        $this->assertStringContainsString('receipt_no', $csv);
        $this->assertStringContainsString($rows[0]['receipt_no'], $csv);
    }

    public function test_reconciliation_flags_a_paid_invoice_with_a_receipt_as_matched(): void
    {
        [$tenant, $version, $invoice] = $this->settleFor('recco');
        $reports = app(FinancialReportService::class);

        $rows = $reports->reconciliation(CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addDay());
        $match = collect($rows)->firstWhere('invoice_no', $invoice->invoice_no);

        $this->assertNotNull($match);
        $this->assertSame('yes', $match['has_receipt']);
    }

    public function test_dashboard_and_export_are_permission_gated(): void
    {
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/billing-dashboard')->assertOk();

        $response = $this->actingAs($this->admin())->get($this->adminBase.'/platform/billing-dashboard/export/revenue');
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));

        $tenant = $this->makeTenant('gatecheck');
        $owner = $this->makeMember($tenant, 'tenant_owner');
        $this->actingAs($owner)->get($this->adminBase.'/platform/billing-dashboard')->assertForbidden();
        $this->actingAs($owner)->get($this->adminBase.'/platform/billing-dashboard/export/revenue')->assertForbidden();
    }
}
