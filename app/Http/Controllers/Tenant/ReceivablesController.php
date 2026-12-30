<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Crm\Models\Customer;
use App\Domain\Receivables\Exceptions\ReceivableException;
use App\Domain\Receivables\Models\ReceivableInvoice;
use App\Domain\Receivables\Models\ReceivablePayment;
use App\Domain\Receivables\Services\ReceivablesService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Accounts Receivable console (registry module `accounts_receivable`). Gated on
 * the `accounts_receivable` entitlement; posts to the shared ledger; audited.
 */
class ReceivablesController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly ReceivablesService $service,
    ) {}

    public function index(): View
    {
        $this->gate('receivables.view');

        $invoices = ReceivableInvoice::query()->with('payments')->orderByDesc('id')->get();

        return view('tenant.receivables', [
            'tenant' => $this->context->tenant(),
            'invoices' => $invoices,
            'customers' => Customer::query()->whereNull('merged_into_id')->orderBy('name')->get(),
            'outstanding' => $invoices->whereIn('status', ReceivableInvoice::OPEN_STATES)->sum(fn ($i) => $i->outstandingMinor()),
            'methods' => ReceivablePayment::METHODS,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'receivables.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('receivables.manage');

        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'customer_name' => ['required', 'string', 'max:160'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->service->issueInvoice([
                'customer_id' => $data['customer_id'] ?? null,
                'customer_name' => $data['customer_name'],
                'amount_minor' => (int) round(((float) $data['amount']) * 100),
                'issue_date' => $data['issue_date'],
                'due_date' => $data['due_date'] ?? null,
                'description' => $data['description'] ?? null,
            ]);
        } catch (ReceivableException $e) {
            return back()->withErrors(['receivables' => $e->getMessage()]);
        }

        return back()->with('status', 'Invoice issued.');
    }

    public function pay(Request $request, ReceivableInvoice $invoice): RedirectResponse
    {
        $this->gate('receivables.manage');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'method' => ['required', Rule::in(ReceivablePayment::METHODS)],
            'reference' => ['nullable', 'string', 'max:160'],
            'received_on' => ['required', 'date'],
        ]);

        try {
            $this->service->recordPayment($invoice, [
                'amount_minor' => (int) round(((float) $data['amount']) * 100),
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'received_on' => $data['received_on'],
            ]);
        } catch (ReceivableException $e) {
            return back()->withErrors(['receivables' => $e->getMessage()]);
        }

        return back()->with('status', "Payment applied to {$invoice->reference}.");
    }

    public function void(ReceivableInvoice $invoice): RedirectResponse
    {
        $this->gate('receivables.manage');

        try {
            $this->service->void($invoice);
        } catch (ReceivableException $e) {
            return back()->withErrors(['receivables' => $e->getMessage()]);
        }

        return back()->with('status', "Invoice {$invoice->reference} voided.");
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'accounts_receivable');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
