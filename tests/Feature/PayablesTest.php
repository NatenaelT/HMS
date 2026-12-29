<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Finance\Exceptions\FinanceException;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Finance\Services\PayablesService;
use App\Domain\Inventory\Models\InventoryItem;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Models\Supplier;
use App\Domain\Inventory\Services\PurchasingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * PRC-05 / FIN-03 — supplier invoice matches the received-goods value, posts a
 * balanced payable, blocks duplicates, and payment reduces the balance.
 */
class PayablesTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    public function test_invoice_matches_po_posts_payable_and_blocks_duplicate(): void
    {
        $tenant = $this->makeTenant('ap_co');

        $this->withinTenant($tenant, function () use ($tenant) {
            $location = StockLocation::create(['tenant_id' => $tenant->id, 'name' => 'Store', 'is_default' => true]);
            $item = InventoryItem::create(['tenant_id' => $tenant->id, 'name' => 'Oil', 'base_unit' => 'ml']);
            $supplier = Supplier::create(['tenant_id' => $tenant->id, 'name' => 'Oil Co']);

            $purchasing = app(PurchasingService::class);
            $payables = app(PayablesService::class);

            // PO 10,000 ml @ 0.02 → received value 20,000 minor.
            $po = $purchasing->createOrder($supplier, $location, [['item' => $item, 'qty' => 10000, 'cost' => 2]]);
            $purchasing->receive($po, [$po->lines()->first()->id => 10000], 'd1');

            // Invoice subtotal matches received value; 15% tax.
            $invoice = $payables->enterInvoice($supplier, 'INV-100', 20000, 3000, Carbon::parse('2027-01-10'), $po->refresh(), Carbon::parse('2027-02-10'));
            $this->assertSame('matched', $invoice->status);

            $entry = JournalEntry::query()->where('source_type', 'supplier_invoice')->firstOrFail();
            $this->assertTrue($entry->balances());
            $this->assertSame(23000, (int) $entry->lines()->sum('credit_minor')); // AP credited total

            // Duplicate supplier invoice number is blocked.
            try {
                $payables->enterInvoice($supplier, 'INV-100', 20000, 3000, Carbon::parse('2027-01-11'));
                $this->fail('Duplicate invoice should be blocked.');
            } catch (FinanceException) {
                // expected
            }

            // Pay it off.
            $invoice = $payables->pay($invoice->refresh(), 23000, 'bank', Carbon::parse('2027-01-15'));
            $this->assertSame('paid', $invoice->status);
            $this->assertSame(0, $invoice->outstandingMinor());
        });
    }

    public function test_invoice_without_matching_value_is_disputed(): void
    {
        $tenant = $this->makeTenant('ap_co2');

        $this->withinTenant($tenant, function () use ($tenant) {
            $location = StockLocation::create(['tenant_id' => $tenant->id, 'name' => 'Store']);
            $item = InventoryItem::create(['tenant_id' => $tenant->id, 'name' => 'Rice', 'base_unit' => 'g']);
            $supplier = Supplier::create(['tenant_id' => $tenant->id, 'name' => 'Grain Co']);

            $purchasing = app(PurchasingService::class);
            $po = $purchasing->createOrder($supplier, $location, [['item' => $item, 'qty' => 5000, 'cost' => 4]]); // received value 20,000
            $purchasing->receive($po, [$po->lines()->first()->id => 5000], 'd1');

            $invoice = app(PayablesService::class)->enterInvoice($supplier, 'INV-9', 25000, 0, Carbon::parse('2027-01-10'), $po->refresh());
            $this->assertSame('disputed', $invoice->status);
        });
    }
}
