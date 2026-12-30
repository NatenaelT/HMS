<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Finance\Models\JournalLine;
use App\Domain\Receivables\Exceptions\ReceivableException;
use App\Domain\Receivables\Models\ReceivableInvoice;
use App\Domain\Receivables\Services\ReceivablesService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Accounts Receivable module (registry `accounts_receivable`): invoice + receipt
 * lifecycle, balanced ledger postings to the AR control account, overpayment
 * guard, entitlement gate and cross-tenant isolation.
 */
class ReceivablesTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): ReceivablesService
    {
        return app(ReceivablesService::class);
    }

    public function test_invoice_and_receipt_post_balanced_ledger_entries(): void
    {
        $tenant = $this->makeTenant('ar_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $invoice = $svc->issueInvoice([
                'customer_name' => 'Acme Corp', 'amount_minor' => 50000, 'issue_date' => '2026-12-01',
            ]);
            $this->assertSame('AR-00001', $invoice->reference);

            // Issue posts Dr 1100 / Cr 4200.
            $issueEntry = JournalEntry::query()->where('source_type', 'ar_invoice')->firstOrFail();
            $issueLines = JournalLine::query()->where('journal_entry_id', $issueEntry->id)->get();
            $this->assertSame((int) $issueLines->sum('debit_minor'), (int) $issueLines->sum('credit_minor'));
            $this->assertSame(50000, (int) $issueLines->sum('debit_minor'));

            // Part payment.
            $svc->recordPayment($invoice, ['amount_minor' => 20000, 'method' => 'bank', 'received_on' => '2026-12-05']);
            $invoice->refresh();
            $this->assertSame('part_paid', $invoice->status);
            $this->assertSame(30000, $invoice->outstandingMinor());

            // Receipt posts Dr bank / Cr 1100, balanced.
            $payEntry = JournalEntry::query()->where('source_type', 'ar_payment')->firstOrFail();
            $payLines = JournalLine::query()->where('journal_entry_id', $payEntry->id)->get();
            $this->assertSame((int) $payLines->sum('debit_minor'), (int) $payLines->sum('credit_minor'));

            // Settle the rest.
            $svc->recordPayment($invoice, ['amount_minor' => 30000, 'method' => 'cash', 'received_on' => '2026-12-06']);
            $this->assertSame('paid', $invoice->refresh()->status);
        });
    }

    public function test_overpayment_is_rejected(): void
    {
        $tenant = $this->makeTenant('ar_b');

        $this->withinTenant($tenant, function () {
            $invoice = $this->service()->issueInvoice(['customer_name' => 'X', 'amount_minor' => 10000, 'issue_date' => '2026-12-01']);
            $this->expectException(ReceivableException::class);
            $this->service()->recordPayment($invoice, ['amount_minor' => 15000, 'method' => 'cash', 'received_on' => '2026-12-02']);
        });
    }

    public function test_invoices_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('ar_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->issueInvoice(['customer_name' => 'Secret', 'amount_minor' => 1000, 'issue_date' => '2026-12-01'])->id;
        });

        $tenantB = $this->makeTenant('ar_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(ReceivableInvoice::query()->find($id));
            $this->assertSame(0, ReceivableInvoice::query()->count());
        });

        $this->assertNotNull(ReceivableInvoice::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/receivables')->assertOk()->assertSee('receivable');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'accounts_receivable'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'accounts_receivable');
    }
}
