<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Finance\Exceptions\FinanceException;
use App\Domain\Finance\Models\AccountingPeriod;
use App\Domain\Finance\Models\SupplierInvoice;
use App\Domain\Finance\Services\PayablesService;
use App\Domain\Finance\Services\PeriodService;
use App\Domain\Finance\Services\ReportService;
use App\Domain\Inventory\Models\PurchaseOrder;
use App\Domain\Inventory\Models\Supplier;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Finance & control (FIN, RPT). Reports off the subledger, period lock/reopen and
 * supplier payables. Feature-gated on the 'finance' entitlement; every report is
 * tenant-scoped so it can never surface another tenant's rows (AT-10).
 */
class FinanceController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly ReportService $reports,
        private readonly PeriodService $periods,
        private readonly PayablesService $payables,
    ) {}

    public function index(Request $request): View
    {
        $this->gate('finance.reports.view');

        $from = $request->date('from') ?? now()->startOfMonth();
        $to = $request->date('to') ?? now()->endOfMonth();

        return view('tenant.finance', [
            'tenant' => $this->context->tenant(),
            'from' => $from,
            'to' => $to,
            'daily' => $this->reports->dailyRevenue($from, $to),
            'paymentMix' => $this->reports->paymentMix($from, $to),
            'tax' => $this->reports->taxCollectedMinor($from, $to),
            'apAging' => $this->reports->apAging(),
            'periods' => AccountingPeriod::query()->orderByDesc('start_date')->take(12)->get(),
            'invoices' => SupplierInvoice::query()->whereIn('status', ['open', 'matched', 'disputed'])->latest()->take(20)->get(),
            'suppliers' => Supplier::query()->where('is_active', true)->get(),
            'purchaseOrders' => PurchaseOrder::query()->whereIn('status', ['approved', 'partially_received', 'received'])->get(),
        ]);
    }

    public function exportDailyRevenue(Request $request): Response
    {
        $this->gate('finance.reports.view');
        $from = $request->date('from') ?? now()->startOfMonth();
        $to = $request->date('to') ?? now()->endOfMonth();

        $csv = $this->reports->toCsv(['date', 'revenue_minor', 'tax_minor'], $this->reports->dailyRevenue($from, $to));

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="daily-revenue.csv"',
        ]);
    }

    public function lockPeriod(Request $request): RedirectResponse
    {
        $this->gate('finance.periods.manage');
        $data = $request->validate(['label' => ['required', 'string'], 'reason' => ['required', 'string', 'max:200']]);

        $period = AccountingPeriod::query()->where('label', $data['label'])->firstOrFail();
        $this->periods->lock($period, $data['reason']);

        return back()->with('status', "Period {$data['label']} locked.");
    }

    public function reopenPeriod(Request $request, AccountingPeriod $period): RedirectResponse
    {
        $this->gate('finance.periods.manage');
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $this->periods->reopen($period, $data['reason']);

        return back()->with('status', "Period {$period->label} reopened.");
    }

    public function enterInvoice(Request $request): RedirectResponse
    {
        $this->gate('finance.payables.manage');
        $data = $request->validate([
            'supplier_id' => ['required', 'integer'],
            'purchase_order_id' => ['nullable', 'integer'],
            'number' => ['required', 'string', 'max:60'],
            'subtotal_minor' => ['required', 'integer', 'min:0'],
            'tax_minor' => ['nullable', 'integer', 'min:0'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
        ]);

        try {
            $invoice = $this->payables->enterInvoice(
                Supplier::findOrFail($data['supplier_id']),
                $data['number'],
                $data['subtotal_minor'],
                $data['tax_minor'] ?? 0,
                Carbon::parse($data['invoice_date']),
                $data['purchase_order_id'] ? PurchaseOrder::find($data['purchase_order_id']) : null,
                $data['due_date'] ? Carbon::parse($data['due_date']) : null,
            );
        } catch (FinanceException $e) {
            return back()->withErrors(['finance' => $e->getMessage()]);
        }

        return back()->with('status', "Invoice {$invoice->number} recorded ({$invoice->status}).");
    }

    public function payInvoice(Request $request, SupplierInvoice $supplierInvoice): RedirectResponse
    {
        $this->gate('finance.payables.manage');
        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
            'method' => ['required', 'in:cash,card_ref,mobile,bank'],
        ]);

        try {
            $this->payables->pay($supplierInvoice, $data['amount_minor'], $data['method'], now());
        } catch (FinanceException $e) {
            return back()->withErrors(['finance' => $e->getMessage()]);
        }

        return back()->with('status', "Payment recorded for {$supplierInvoice->number}.");
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        $this->quota->requireFeature($tenant, 'finance');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
