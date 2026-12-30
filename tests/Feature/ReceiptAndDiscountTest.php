<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Billing\Gateways\ChapaSimulatorGateway;
use App\Domain\Billing\Models\PaymentAttempt;
use App\Domain\Billing\Models\SubscriptionReceipt;
use App\Domain\Commercial\CheckoutService;
use App\Domain\Commercial\DiscountService;
use App\Domain\Commercial\Exceptions\CheckoutException;
use App\Domain\Commercial\Models\CheckoutQuotation;
use App\Domain\Commercial\Models\Discount;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Spec §23 (receipts) and §24 (discounts/promo codes). Receipts are issued once
 * per verified payment; promo codes are validated and priced on the server.
 */
class ReceiptAndDiscountTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private string $base = 'http://addisgrand.betanor.et';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        ChapaSimulatorGateway::reset();
    }

    private function owner(): User
    {
        return User::where('email', 'owner@addisgrand.test')->firstOrFail();
    }

    private function tenant(): Tenant
    {
        return Tenant::where('slug', 'addisgrand')->firstOrFail();
    }

    private function publishedVersion(): PlanVersion
    {
        return PlanVersion::where('state', 'published')->firstOrFail();
    }

    public function test_receipt_is_issued_once_for_a_verified_payment(): void
    {
        $version = $this->publishedVersion();

        $this->actingAs($this->owner())
            ->post($this->base.'/billing/checkout', ['plan_version_id' => $version->id])
            ->assertRedirect();
        $attempt = PaymentAttempt::where('tenant_id', $this->tenant()->id)->latest()->firstOrFail();

        // Pay (signed simulated webhook) — then replay the same webhook.
        $this->post('http://hospitality.betanor.et/_sim/chapa/pay', ['tx_ref' => $attempt->tx_ref]);
        $this->post('http://hospitality.betanor.et/_sim/chapa/pay', ['tx_ref' => $attempt->tx_ref]);

        $receipts = SubscriptionReceipt::acrossTenants()
            ->where('tenant_id', $this->tenant()->id)
            ->where('billing_invoice_id', $attempt->billing_invoice_id)
            ->get();

        $this->assertCount(1, $receipts);
        $this->assertSame((int) $attempt->amount_minor, (int) $receipts->first()->amount_minor);
    }

    public function test_percentage_discount_is_computed_on_the_server(): void
    {
        $discounts = app(DiscountService::class);
        Discount::create(['code' => 'SAVE10', 'name' => '10% off', 'type' => 'percentage', 'value' => 10, 'is_active' => true]);

        $result = $discounts->apply('SAVE10', $this->publishedVersion(), 200000);
        $this->assertSame(20000, $result['discount_minor']);
    }

    public function test_fixed_discount_is_capped_to_subtotal(): void
    {
        $discounts = app(DiscountService::class);
        Discount::create(['code' => 'BIG', 'name' => 'Flat', 'type' => 'fixed', 'value' => 500000, 'is_active' => true]);

        $this->assertSame(150000, $discounts->apply('BIG', $this->publishedVersion(), 150000)['discount_minor']);
    }

    public function test_expired_and_min_purchase_codes_are_rejected(): void
    {
        $discounts = app(DiscountService::class);
        Discount::create(['code' => 'OLD', 'name' => 'Expired', 'type' => 'percentage', 'value' => 10, 'is_active' => true, 'expires_at' => now()->subDay()]);
        Discount::create(['code' => 'MIN', 'name' => 'Min spend', 'type' => 'percentage', 'value' => 10, 'is_active' => true, 'min_purchase_minor' => 999999999]);

        $version = $this->publishedVersion();

        try {
            $discounts->apply('OLD', $version, 200000);
            $this->fail('expired code should be rejected');
        } catch (CheckoutException) {
        }

        $this->expectException(CheckoutException::class);
        $discounts->apply('MIN', $version, 200000);
    }

    public function test_quote_applies_promo_and_convert_counts_use(): void
    {
        $tenant = $this->makeTenant('promo-co');
        $version = $this->publishedVersion();
        $checkout = app(CheckoutService::class);
        $discount = Discount::create(['code' => 'WELCOME', 'name' => 'Welcome', 'type' => 'percentage', 'value' => 10, 'is_active' => true, 'max_uses' => 1]);

        $quote = $checkout->quote($tenant, $version, 'monthly', [], null, 'WELCOME');

        $expectedDiscount = intdiv((int) $version->price_minor * 10, 100);
        $this->assertSame($expectedDiscount, $quote->discount_minor);
        $this->assertSame((int) $version->price_minor + (int) $version->setup_fee_minor - $expectedDiscount, $quote->total_minor);
        $this->assertSame(CheckoutQuotation::STATUS_QUOTED, $quote->status);

        $checkout->convertToInvoice($quote);
        $this->assertSame(1, $discount->fresh()->used_count);
    }

    public function test_quote_rejects_a_used_up_code(): void
    {
        $tenant = $this->makeTenant('used-co');
        $version = $this->publishedVersion();
        Discount::create(['code' => 'ONCE', 'name' => 'Once', 'type' => 'percentage', 'value' => 10, 'is_active' => true, 'max_uses' => 1, 'used_count' => 1]);

        $this->expectException(CheckoutException::class);
        app(CheckoutService::class)->quote($tenant, $version, 'monthly', [], null, 'ONCE');
    }
}
