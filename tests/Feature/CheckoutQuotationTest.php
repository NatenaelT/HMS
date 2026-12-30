<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\CheckoutService;
use App\Domain\Commercial\Exceptions\CheckoutException;
use App\Domain\Commercial\Models\Addon;
use App\Domain\Commercial\Models\CheckoutQuotation;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\PricingCalculator;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Spec §6/§7/§9/§35 — the checkout backbone prices every subscription on the
 * server, stores an immutable quotation snapshot before payment, and a customer
 * can never set a price or quantity through a request. Trials follow the
 * package's configured policy.
 */
class CheckoutQuotationTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function calculator(): PricingCalculator
    {
        return app(PricingCalculator::class);
    }

    private function checkout(): CheckoutService
    {
        return app(CheckoutService::class);
    }

    private function publishedVersion(): PlanVersion
    {
        return PlanVersion::where('state', 'published')->firstOrFail();
    }

    public function test_price_is_computed_from_the_published_plan(): void
    {
        $version = $this->publishedVersion();
        $result = $this->calculator()->price($version, 'monthly');

        $this->assertSame((int) $version->price_minor + (int) $version->setup_fee_minor, $result['total_minor']);
        $this->assertSame($version->currency, $result['currency']);
    }

    public function test_unconfigured_billing_cycle_is_rejected(): void
    {
        $version = $this->publishedVersion(); // seeder sets no annual price
        $this->expectException(CheckoutException::class);
        $this->calculator()->price($version, 'annual');
    }

    public function test_addons_are_priced_from_the_catalogue(): void
    {
        $version = $this->publishedVersion();
        Addon::create([
            'code' => 'slice3_extra_pos', 'name' => 'Extra POS terminal', 'category' => 'pos',
            'price_minor' => 50000, 'currency' => $version->currency, 'billing_frequency' => 'monthly',
            'is_active' => true,
        ]);

        $result = $this->calculator()->price($version, 'monthly', [['code' => 'slice3_extra_pos', 'quantity' => 2]]);

        $this->assertSame(100000, $result['addons_amount_minor']);
        $this->assertSame((int) $version->price_minor + 100000 + (int) $version->setup_fee_minor, $result['total_minor']);
    }

    public function test_unknown_addon_is_rejected(): void
    {
        $this->expectException(CheckoutException::class);
        $this->calculator()->price($this->publishedVersion(), 'monthly', [['code' => 'ghost_addon']]);
    }

    public function test_quote_stores_an_immutable_snapshot_and_is_tenant_scoped(): void
    {
        $tenantA = $this->makeTenant('quote-a');
        $tenantB = $this->makeTenant('quote-b');
        $version = $this->publishedVersion();

        $quote = $this->checkout()->quote($tenantA, $version, 'monthly');

        $this->assertSame(CheckoutQuotation::STATUS_QUOTED, $quote->status);
        $this->assertSame((int) $version->price_minor + (int) $version->setup_fee_minor, $quote->total_minor);
        $this->assertDatabaseHas('audit_events', ['action' => 'commercial.quotation.created', 'tenant_id' => $tenantA->id]);

        // Tenant B cannot see tenant A's quotation.
        $this->withinTenant($tenantB, function () use ($quote) {
            $this->assertNull(CheckoutQuotation::find($quote->id));
        });
    }

    public function test_convert_to_invoice_uses_the_server_total(): void
    {
        $tenant = $this->makeTenant('convert');
        $version = $this->publishedVersion();

        $quote = $this->checkout()->quote($tenant, $version, 'monthly');
        $invoice = $this->checkout()->convertToInvoice($quote);

        $this->assertSame($quote->total_minor, (int) $invoice->amount_minor);
        $this->assertSame('open', $invoice->status);
        $this->assertSame(CheckoutQuotation::STATUS_CONVERTED, $quote->fresh()->status);
        $this->assertSame($invoice->id, $quote->fresh()->billing_invoice_id);
    }

    public function test_checkout_endpoint_ignores_a_browser_supplied_price(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $tenant = Tenant::where('slug', 'addisgrand')->firstOrFail();
        $version = $this->publishedVersion();

        $this->actingAs($owner)->post('http://addisgrand.betanor.et/billing/checkout', [
            'plan_version_id' => $version->id,
            'amount_minor' => 1,      // attempt to tamper
            'total_minor' => 1,       // attempt to tamper
        ])->assertRedirect();

        // The invoice carries the SERVER price, not the posted "1".
        $this->assertDatabaseHas('billing_invoices', [
            'tenant_id' => $tenant->id,
            'plan_version_id' => $version->id,
            'amount_minor' => (int) $version->price_minor + (int) $version->setup_fee_minor,
            'status' => 'open',
        ]);
        $this->assertDatabaseHas('checkout_quotations', ['tenant_id' => $tenant->id, 'status' => 'converted']);
    }

    public function test_start_trial_follows_package_policy(): void
    {
        $tenant = $this->makeTenant('trial');
        $version = PlanVersion::where('state', 'published')->where('trial_days', '>', 0)->firstOrFail();

        $sub = $this->checkout()->startTrial($tenant, $version);

        $this->assertSame('trial', $sub->state);
        $this->assertNotNull($sub->trial_ends_at);
        $this->assertDatabaseHas('audit_events', ['action' => 'commercial.trial.started', 'tenant_id' => $tenant->id]);
    }
}
