<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Finance\Models\AccountingPeriod;
use App\Domain\Tax\Exceptions\TaxException;
use App\Domain\Tax\Models\TaxFiling;
use App\Domain\Tax\Models\TaxRate;
use App\Domain\Tax\Services\TaxService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Tax & fiscal console (registry module `tax_fiscal`). Gated on the `tax_fiscal`
 * entitlement; tenant-scoped and audited. Returns reconcile to the GL
 * tax-payable account.
 */
class TaxController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly TaxService $service,
    ) {}

    public function index(): View
    {
        $this->gate('tax.view');

        $periods = AccountingPeriod::query()->orderByDesc('start_date')->get();
        $payableByPeriod = [];
        foreach ($periods as $period) {
            $payableByPeriod[$period->id] = $this->service->ledgerTaxPayableMinor($period);
        }

        return view('tenant.tax', [
            'tenant' => $this->context->tenant(),
            'rates' => TaxRate::query()->orderBy('code')->get(),
            'filings' => TaxFiling::query()->with('period')->orderByDesc('id')->get(),
            'periods' => $periods,
            'payableByPeriod' => $payableByPeriod,
            'kinds' => TaxRate::KINDS,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'tax.manage'),
        ]);
    }

    public function storeRate(Request $request): RedirectResponse
    {
        $this->gate('tax.manage');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:160'],
            'kind' => ['required', Rule::in(TaxRate::KINDS)],
            'rate_pct' => ['required', 'numeric', 'min:0', 'max:1000'],
        ]);

        try {
            $this->service->addRate([
                'code' => $data['code'],
                'name' => $data['name'],
                'kind' => $data['kind'],
                'rate_bps' => (int) round(((float) $data['rate_pct']) * 100),
            ]);
        } catch (TaxException $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }

        return back()->with('status', 'Rate saved.');
    }

    public function storeFiling(Request $request): RedirectResponse
    {
        $this->gate('tax.manage');

        $data = $request->validate([
            'accounting_period_id' => ['required', 'integer'],
            'kind' => ['required', Rule::in(TaxRate::KINDS)],
            'taxable_base' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'tax_due' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'reference' => ['nullable', 'string', 'max:160'],
        ]);

        $period = AccountingPeriod::query()->find($data['accounting_period_id']);
        abort_if($period === null, 404);

        try {
            $this->service->createFiling(
                $period,
                $data['kind'],
                (int) round(((float) $data['taxable_base']) * 100),
                (int) round(((float) $data['tax_due']) * 100),
                $data['reference'] ?? null,
            );
        } catch (TaxException $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }

        return back()->with('status', 'Return created.');
    }

    public function advanceFiling(Request $request, TaxFiling $filing): RedirectResponse
    {
        $this->gate('tax.manage');

        $data = $request->validate([
            'action' => ['required', Rule::in(['file', 'pay'])],
        ]);

        try {
            $data['action'] === 'file'
                ? $this->service->markFiled($filing)
                : $this->service->markPaid($filing);
        } catch (TaxException $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }

        return back()->with('status', 'Return updated.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'tax_fiscal');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
